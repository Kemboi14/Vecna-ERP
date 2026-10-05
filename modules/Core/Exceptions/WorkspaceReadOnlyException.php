<?php

namespace Modules\Core\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class WorkspaceReadOnlyException extends HttpException
{
    public function __construct(?string $reason = null)
    {
        parent::__construct(403, $reason ?? 'Your workspace is in read-only mode. Please update your subscription to continue.');
    }
}
