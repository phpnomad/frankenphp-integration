"""Leak check for the smoke app.

Sends mixed requests in random order over keep-alive connections at 8-way
concurrency. Fails a response when its status, body or headers do not match
its own request, which is how one request's state reaching another shows up.

Usage: python3 correctness.py <requests> [port] [--max-count N]
"""
import collections, http.client, json, random, sys, threading

N = int(sys.argv[1])
PORT = int(sys.argv[2]) if len(sys.argv) > 2 and not sys.argv[2].startswith('--') else 8099
MAX_COUNT = int(sys.argv[sys.argv.index('--max-count') + 1]) if '--max-count' in sys.argv else None
C = 8


def make(kind):
    n = random.randint(1, 10**6)
    if kind == 'echo':
        return ('GET', f'/echo?name=u{n}', {}, None, dict(status=200, body=f'hello u{n}', name=f'u{n}'))
    if kind == 'echo_origin':
        o = f'https://o{n}.example'
        return ('GET', f'/echo?name=o{n}', {'Origin': o}, None, dict(status=200, body=f'hello o{n}', name=f'o{n}', origin=o))
    if kind == 'echo_json':
        return ('POST', '/echo', {'Content-Type': 'application/json'}, json.dumps({'name': f'j{n}'}),
                dict(status=200, body=f'hello j{n}', name=f'j{n}'))
    if kind == 'missing':
        return ('GET', '/echo?name=missing', {}, None, dict(status=404, body='{"error":"Not found."}', name='missing', json=True))
    if kind == 'item':
        return ('GET', f'/items/{n}', {}, None, dict(status=201, body=f'item {n}', item=str(n)))
    if kind == 'tenant':
        return ('GET', f'/tenant?t=t{n}', {}, None, dict(status=200, body=f'prev=none now=t{n}'))
    if kind == 'boom':
        return ('GET', '/boom', {}, None, dict(status=500, body='', boom=True))
    raise ValueError(kind)


KINDS = ['echo', 'echo_origin', 'echo_json', 'missing', 'item', 'tenant', 'boom']
seq = [random.choice(KINDS) for _ in range(N)]
res = collections.Counter()
fails = []
counts = []
lock = threading.Lock()
idx = [0]


def check(r, body, exp):
    problems = []
    h = {k.lower(): v for k, v in r.getheaders()}
    if r.status != exp['status']:
        problems.append(f"status {r.status} != {exp['status']}")
    if body != exp['body']:
        problems.append(f"body {body[:80]!r} != {exp['body']!r}")
    if exp.get('boom'):
        if 'x-half' in h:
            problems.append('half-written header leaked from a failed request')
        return problems
    if h.get('x-frame-options') != 'DENY':
        problems.append('missing X-Frame-Options')
    if 'origin' in exp:
        if h.get('x-echo-origin') != exp['origin']:
            problems.append(f"X-Echo-Origin {h.get('x-echo-origin')} != {exp['origin']}")
    elif 'x-echo-origin' in h:
        problems.append(f"leaked X-Echo-Origin {h['x-echo-origin']}")
    if 'item' in exp:
        if h.get('x-id') != exp['item']:
            problems.append(f"X-Id {h.get('x-id')} != {exp['item']}")
    elif 'x-id' in h:
        problems.append(f"leaked X-Id {h['x-id']}")
    if 'name' in exp:
        if h.get('x-request-name') != exp['name']:
            problems.append(f"X-Request-Name {h.get('x-request-name')} != {exp['name']}")
    elif 'x-request-name' in h and 'item' not in exp:
        problems.append(f"leaked X-Request-Name {h['x-request-name']}")
    if exp.get('json'):
        if h.get('content-type') != 'application/json':
            problems.append('missing JSON Content-Type')
    elif h.get('content-type') == 'application/json':
        problems.append('leaked JSON Content-Type')
    if 'x-worker-count' in h:
        with lock:
            counts.append(int(h['x-worker-count']))
    return problems


def work():
    conn = http.client.HTTPConnection('127.0.0.1', PORT, timeout=30)
    while True:
        with lock:
            i = idx[0]
            idx[0] += 1
        if i >= N:
            return
        kind = seq[i]
        m, p, hdrs, b, exp = make(kind)
        try:
            conn.request(m, p, body=b, headers=hdrs)
            r = conn.getresponse()
            body = r.read().decode()
        except Exception as e:  # reconnect after a worker restart closes the socket
            conn.close()
            conn = http.client.HTTPConnection('127.0.0.1', PORT, timeout=30)
            conn.request(m, p, body=b, headers=hdrs)
            r = conn.getresponse()
            body = r.read().decode()
        problems = check(r, body, exp)
        with lock:
            res[(kind, not problems)] += 1
            if problems and len(fails) < 8:
                fails.append((kind, p, problems))


threads = [threading.Thread(target=work) for _ in range(C)]
[t.start() for t in threads]
[t.join() for t in threads]
for k, v in sorted(res.items()):
    print(k, v)
failures = sum(v for (k, ok), v in res.items() if not ok)
print('requests', N, 'failures', failures)
if counts:
    print('max X-Worker-Count', max(counts))
for f in fails:
    print('FAIL', f)
if MAX_COUNT is not None and counts and max(counts) > MAX_COUNT:
    print(f'FAIL worker served more than {MAX_COUNT} requests')
    sys.exit(1)
sys.exit(1 if failures else 0)
