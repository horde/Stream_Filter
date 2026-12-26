<?php

declare(strict_types=1);

/**
 * Copyright 2009-2026 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @author Michael Slusarz <slusarz@horde.org>
 * @author Angelo Milazzo <bsod85@gmail.com>
 */

namespace Horde\Stream\Filter;

use php_user_filter;

class Eol extends php_user_filter
{
    public const FILTER_NAME = 'horde.stream.filter.eol';

    /** @var string[] */
    private array $search = [];

    private string|array $replace = '';

    /**
     * Did the previous bucket end with \r? A \n at the start of the next
     * bucket then belongs to the same line break.
     */
    private bool $afterCr = false;

    public static function register(): void
    {
        if (in_array(self::FILTER_NAME, stream_get_filters())) {
            return;
        }
        stream_filter_register(self::FILTER_NAME, static::class);
    }

    public function onCreate(): bool
    {
        $eol = $this->params['eol'] ?? "\r\n";

        if (!strlen($eol)) {
            $this->search = ["\r", "\n"];
            $this->replace = '';
        } elseif (in_array($eol, ["\r", "\n"])) {
            $this->search = ["\r\n", ($eol === "\r") ? "\n" : "\r"];
            $this->replace = $eol;
        } else {
            $this->search = ["\r\n", "\r", "\n"];
            $this->replace = ["\n", "\n", $eol];
        }

        return true;
    }

    public function filter($in, $out, &$consumed, $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            if ($bucket->data !== '') {
                $start = ($this->afterCr && $bucket->data[0] === "\n") ? 1 : 0;
                $this->afterCr = str_ends_with($bucket->data, "\r");
                $bucket->data = str_replace($this->search, $this->replace, substr($bucket->data, $start));
            }

            $consumed += $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }

        // The stream may be rewound and read again.
        if ($closing) {
            $this->afterCr = false;
        }

        return PSFS_PASS_ON;
    }
}
