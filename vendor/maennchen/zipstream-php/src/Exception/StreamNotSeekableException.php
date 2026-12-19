<?php

declare(strict_types=1);

namespace WPFactory\CEXL\Vendor\ZipStream\Exception;

use WPFactory\CEXL\Vendor\ZipStream\Exception;

/**
 * This Exception gets invoked if a non seekable stream is
 * provided and zero headers are disabled.
 */
class StreamNotSeekableException extends Exception
{
    /**
     * @internal
     */
    public function __construct()
    {
        parent::__construct('enableZeroHeader must be enable to add non seekable streams');
    }
}
