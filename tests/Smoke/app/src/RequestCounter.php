<?php

namespace Smoke;

/** Counts requests served by this worker. Not reset, on purpose. */
class RequestCounter
{
    public int $count = 0;
}
