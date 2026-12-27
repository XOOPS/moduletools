<?php

declare(strict_types=1);

if (!function_exists('xoops_loadLanguage')) {
    function xoops_loadLanguage(string $name, string $module): bool
    {
        unset($name, $module);

        return true;
    }
}

if (!class_exists('XoopsObject')) {
    class XoopsObject
    {
        public array $vars = [];
    }
}

if (!class_exists('XoopsDatabase')) {
    abstract class XoopsDatabase
    {
    }
}

if (!class_exists('XoopsObjectTree')) {
    require_once __DIR__ . '/core-object-tree.php';
}

if (!class_exists('XoopsPersistableObjectHandler')) {
    class XoopsPersistableObjectHandler
    {
        /** A new object of the handler's class, as in core. */
        public function create($isNew = true)
        {
            return new XoopsObject();
        }
    }
}

if (!class_exists('XoopsUser')) {
    /** Just enough of a user for the admin gates: isAdmin() and getGroups() answer what the test sets. */
    class XoopsUser
    {
        /** @param list<int|string> $groups core returns group ids as strings */
        public function __construct(private readonly bool $admin = false, private readonly array $groups = [])
        {
        }

        public function isAdmin(): bool
        {
            return $this->admin;
        }

        /** @return list<int|string> */
        public function getGroups(): array
        {
            return $this->groups;
        }
    }
}

if (!class_exists('XoopsModule')) {
    /** Just enough of a module for "which module is being served": getVar('dirname') answers what the test sets. */
    class XoopsModule extends XoopsObject
    {
        public function __construct(private readonly string $dirname = '')
        {
        }

        public function getVar(string $key): ?string
        {
            return 'dirname' === $key ? $this->dirname : null;
        }
    }
}

if (!class_exists('XoopsMediaUploader')) {
    /** Records which upload fields reached the uploader and were moved; every upload "succeeds" as "saved-<field>". */
    class XoopsMediaUploader
    {
        /** @var list<string> */
        public static array $fetched = [];
        /** @var list<string> */
        public static array $uploaded = [];
        /** @var list<string> fields whose file fails core's type check (run by upload() and the preflight) */
        public static array $badType = [];
        public ?string $mediaName = null;
        public ?string $mediaTmpName = null;
        public ?string $targetFileName = null;
        /** @var array<int, string> as core, abridged */
        public array $imageExtensions = [1 => 'gif', 2 => 'jpg', 3 => 'png'];
        private string $field = '';
        /** @var list<string> */
        private array $errors = [];

        public function checkMimeType(): bool
        {
            return !in_array($this->field, self::$badType, true);
        }

        public function __construct(string $uploadDir, array $allowedMimeTypes, int $maxFileSize, int $maxWidth = 0, int $maxHeight = 0)
        {
        }

        public function fetchMedia(string $field): bool
        {
            self::$fetched[] = $this->field = $field;
            $this->mediaName = $_FILES[$field]['name'] ?? null;
            $this->mediaTmpName = $_FILES[$field]['tmp_name'] ?? null;

            return true;
        }

        public function setErrors(string $error): void
        {
            $this->errors[] = $error;
        }

        public function upload(): bool
        {
            if (!$this->checkMimeType()) {
                return false;
            }
            self::$uploaded[] = $this->field;

            return true;
        }

        public function getSavedFileName(): string
        {
            return 'saved-' . $this->field;
        }

        /** @return list<string> */
        public function getErrors(bool $ashtml = true): array
        {
            return $this->checkMimeType() ? $this->errors : [...$this->errors, $this->field . ': type not allowed'];
        }
    }
}

if (!function_exists('redirect_header')) {
    // The library redirects instead of writing; in tests the redirect becomes an exception.
    function redirect_header(string $url, int $time = 0, string $message = ''): never
    {
        throw new \RuntimeException($message);
    }
}

if (!function_exists('xoops_getenv')) {
    function xoops_getenv(string $key): string
    {
        return (string) ($_SERVER[$key] ?? '');
    }
}

if (!function_exists('xoops_cp_header')) {
    function xoops_cp_header(): void
    {
    }
}

if (!function_exists('xoops_cp_footer')) {
    function xoops_cp_footer(): void
    {
    }
}

if (!function_exists('xoops_confirm')) {
    function xoops_confirm(array $fields, string $action, string $message, string $submit = '', bool $addtoken = true): void
    {
        $GLOBALS['moduletoolsTestConfirmation'] = [$fields, $action];
    }
}
