<?php

declare(strict_types=1);

// Core stand-ins for Blocksadmin::deleteBlock(), loaded in a separate process only.

if (!class_exists('XoopsBlock', false)) {
    class XoopsBlock
    {
        public function __construct(public int $bid = 0)
        {
        }

        public function getVar(string $key, string $format = 's'): string
        {
            return $key === 'block_type' ? 'C' : '';
        }
    }
}

if (!function_exists('xoops_getHandler')) {
    function xoops_getHandler(string $name): object
    {
        return $GLOBALS['blockDeleteHandler'];
    }
}

defined('_AM_SYSTEM_DBUPDATED') || define('_AM_SYSTEM_DBUPDATED', 'Database updated successfully!');
