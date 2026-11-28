<?php

declare(strict_types=1);

namespace DocKeeper\Controller;

use DocKeeper\Http\Request;
use DocKeeper\Http\ResponseInterface;

/** Contract implemented by every v1 endpoint. */
interface ControllerInterface
{
    public function handle(Request $request): ResponseInterface;
}
