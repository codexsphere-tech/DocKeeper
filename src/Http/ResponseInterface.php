<?php

declare(strict_types=1);

namespace DocKeeper\Http;

/** Common contract for JSON, text, and streamed HTTP responses. */
interface ResponseInterface
{
    public function send(): void;
}
