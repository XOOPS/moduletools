<?php

declare(strict_types=1);

/**
 * Child process for ExportRenderTest: streams one CSV through Export::render(), which
 * ends the process. Usage: php export-render.php '<fields as JSON, or false>' ['<methods as JSON>' [old]]
 * Minimal stand-ins for the three core classes Export needs; no XOOPS boot.
 */

// This checkout's vendor/; else the vendor/ folder this package is installed in (<project>/vendor/xoops/
// moduletools); else, for a copy in a XOOPS core's xoops_lib/local/moduletools, xoops_lib/vendor/.
foreach ([dirname(__DIR__, 2) . '/vendor/autoload.php', dirname(__DIR__, 4) . '/autoload.php', dirname(__DIR__, 4) . '/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require_once $autoload;
        break;
    }
}

abstract class CriteriaElement
{
}

class XoopsObject
{
    public array $vars = [];

    public function formattedTitle(): string
    {
        return 'Formatted, ' . $this->getVar('title');
    }

    public function getVar(string $key, string $format = 's'): mixed
    {
        return $this->vars[$key]['value'];
    }
}

class XoopsPersistableObjectHandler
{
    public function create(bool $isNew): XoopsObject
    {
        $object = new XoopsObject();
        foreach (['id' => '7', 'title' => 'Hello', 'body' => 'Text', 'created' => '2026-11-25'] as $key => $value) {
            $object->vars[$key] = ['value' => $value];
        }

        return $object;
    }

    public function getObjects(?CriteriaElement $criteria = null): array
    {
        return [$this->create(false)];
    }
}

$fields = json_decode($argv[1] ?? 'false', true);
$export = new Xoops\ModuleTools\Admin\Export(new XoopsPersistableObjectHandler(), null, $fields);
$methods = json_decode($argv[2] ?? '[]', true);
if ($methods !== []) {
    // A third argument 'old' sets the map through the deprecated, unchecked name.
    ($argv[3] ?? '') === 'old' ? $export->setOuptutMethods($methods) : $export->setOutputMethods($methods);
}
$export->render('items.csv');
