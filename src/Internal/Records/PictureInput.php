<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

use Xmf\Request;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Records\Field;
use Xoops\ModuleTools\Records\Record;

/**
 * The form element for a picture, with three sources: a file from the computer,
 * an address on the web, and the image manager of the core.
 *
 * What is stored: the name of an uploaded file, a whole address, or an address
 * on this site that begins with "/" (image manager).
 *
 * @internal
 */
final class PictureInput
{
    private const KEEP = 'keep';
    private const NONE = 'none';
    private const FILE = 'file';
    private const WEB = 'web';
    private const MANAGER = 'manager';

    /** Pictures of the image manager, and those that a module brings for its samples; without the address of the site. */
    private const ON_THIS_SITE = '~^/((?:uploads|modules/\w+/assets/images)/(?:[\w-][\w. -]*/)*[\w-][\w. -]*\.(?:jpe?g|png|gif|webp|avif|svg)|image\.php\?id=\d+)$~iD';

    /** @var list<string> pictures that were copied for the form of this request */
    private static array $copied = [];

    public static function isOnThisSite(string $value): bool
    {
        return preg_match(self::ON_THIS_SITE, $value) === 1;
    }

    /** Files that somebody chose before he decided for another source must not be stored. */
    public static function dropUnused(): void
    {
        foreach (array_keys($_FILES) as $name) {
            $source = self::source((string) $name);
            if ($source !== '' && $source !== self::FILE) {
                unset($_FILES[$name]);
            }
        }
    }

    /** Takes over what was sent for the pictures of a record. Problems become errors of the record. */
    public static function read(Record $record): void
    {
        foreach ($record::withRole('image') as $field) {
            $source = self::source($field->name);
            if ($source === '' || $record->vars[$field->name]['displayOnForm'] === false) {
                continue;
            }
            $value = match ($source) {
                self::NONE => '',
                self::WEB => self::fromWeb($record, $field),
                self::MANAGER => self::fromManager($record, $field),
                default => null,
            };
            if ($value !== null) {
                $record->setVar($field->name, $value);
            }
        }
    }

    /** The record was not saved, so nothing uses these copies. */
    public static function forgetCopies(): void
    {
        array_map(static fn (string $file): bool => is_file($file) && @unlink($file), self::$copied);
        self::$copied = [];
    }

    private static function source(string $name): string
    {
        $source = Request::getCmd($name . '_from', '', 'POST');

        return in_array($source, [self::KEEP, self::NONE, self::FILE, self::WEB, self::MANAGER], true) ? $source : '';
    }

    private static function fromWeb(Record $record, Field $field): ?string
    {
        $url = trim(Request::getString($field->name . '_url', '', 'POST'));
        if (preg_match('~^https?://[^\s<>"\'\\\\]+$~iD', $url) !== 1 || (string) parse_url($url, PHP_URL_HOST) === '') {
            $record->setErrors(sprintf(_CO_MTOOLS_RECORD_PICTURE_ADDRESS, $field->label));

            return null;
        }
        $onThisSite = self::withoutSite($url);
        if (self::isOnThisSite($onThisSite)) {
            return $onThisSite;
        }
        if (Request::getInt($field->name . '_copy', 0, 'POST') === 1) {
            $folder = $record->getImageDir(true);
            $name = (new RemotePicture())->save($url, $folder);
            if ($name === '') {
                $record->setErrors(sprintf(_CO_MTOOLS_RECORD_PICTURE_NOT_COPIED, $field->label));

                return null;
            }
            self::$copied[] = rtrim($folder, '/\\') . '/' . $name;

            return $name;
        }
        if ($field->length !== null && mb_strlen($url) > $field->length) {
            $record->setErrors(sprintf(_CO_MTOOLS_RECORD_PICTURE_TOO_LONG, $field->label, $field->length));

            return null;
        }

        return $url;
    }

    /** The image manager writes "[img align=left]address[/img]" or "[img align=left id=5]name[/img]". */
    private static function fromManager(Record $record, Field $field): ?string
    {
        $text = trim(Request::getString($field->name . '_manager', '', 'POST'));
        if (preg_match('~\[img[^\]]*\bid=["\']?(\d+)[^\]]*\]~i', $text, $found) === 1) {
            return '/image.php?id=' . $found[1];
        }
        $address = self::withoutSite(preg_match('~\[img[^\]]*\]([^\[]+)\[/img\]~i', $text, $found) === 1 ? trim($found[1]) : $text);
        if (!self::isOnThisSite($address)) {
            $record->setErrors(sprintf(_CO_MTOOLS_RECORD_PICTURE_CHOOSE, $field->label));

            return null;
        }

        return $address;
    }

    private static function withoutSite(string $url): string
    {
        return str_starts_with($url, XOOPS_URL . '/') ? substr($url, strlen(XOOPS_URL)) : $url;
    }

    public static function element(Field $field, Record $record): \XoopsFormLabel
    {
        $name = $field->name;
        $sent = self::source($name);
        // After an error, a new picture is chosen again; "keep" means the one that is stored.
        $value = in_array($sent, ['', self::KEEP], true) ? (string) $record->getVar($name, 'n') : self::stored($record, $name);
        $chosen = $sent !== '' ? $sent : ($value === '' ? self::FILE : self::KEEP);
        $isWeb = preg_match('~^https?://~i', $value) === 1;
        $url = $sent === '' ? ($isWeb ? $value : '') : Request::getString($name . '_url', '', 'POST');
        $manager = $sent === '' ? '' : Request::getString($name . '_manager', '', 'POST');

        $fields = [
            self::KEEP => $value === '' ? null : '<img src="' . HtmlBuilder::escape($record->fileUrl($value)) . '" alt="" loading="lazy"> <small>' . HtmlBuilder::escape($isWeb || $value[0] === '/' ? $value : (string) preg_replace('/^[0-9a-f]{8}-/', '', $value)) . '</small>',
            self::FILE => '<input type="file" class="form-control" name="' . $name . '" id="' . $name . '" accept="image/jpeg,image/png,image/gif,image/webp" aria-label="' . _CO_MTOOLS_RECORD_PICTURE_FILE . '">',
            self::WEB => '<input type="url" class="form-control" name="' . $name . '_url" value="' . HtmlBuilder::escape($url) . '" placeholder="https://" maxlength="2000" aria-label="' . _CO_MTOOLS_RECORD_PICTURE_WEB . '">'
                . '<label><input type="checkbox" name="' . $name . '_copy" value="1"' . ($sent === '' || Request::getInt($name . '_copy', 0, 'POST') === 1 ? ' checked' : '') . '> ' . _CO_MTOOLS_RECORD_PICTURE_COPY . '</label>'
                . '<small>' . _CO_MTOOLS_RECORD_PICTURE_LIVE . '</small>',
            // The window of the image manager writes into the field with this id.
            self::MANAGER => '<button type="button" class="btn btn-secondary" data-mt-images="' . HtmlBuilder::escape(XOOPS_URL . '/imagemanager.php?target=' . self::target($name)) . '">' . _CO_MTOOLS_RECORD_PICTURE_OPEN . '</button>'
                . '<input type="hidden" name="' . $name . '_manager" id="' . self::target($name) . '" value="' . HtmlBuilder::escape($manager) . '"><span data-mt-chosen></span>',
            self::NONE => $value === '' || $field->required ? null : '',
        ];
        $labels = [
            self::KEEP => _CO_MTOOLS_RECORD_PICTURE_KEEP,
            self::FILE => _CO_MTOOLS_RECORD_PICTURE_FILE,
            self::WEB => _CO_MTOOLS_RECORD_PICTURE_WEB,
            self::MANAGER => _CO_MTOOLS_RECORD_PICTURE_MANAGER,
            self::NONE => _CO_MTOOLS_RECORD_PICTURE_NONE,
        ];
        $html = '';
        foreach ($fields as $source => $inputs) {
            if ($inputs !== null) {
                $html .= '<div class="mt-picture-source"><label><input type="radio" name="' . $name . '_from" value="' . $source . '"' . ($source === $chosen ? ' checked' : '') . '> ' . $labels[$source] . '</label>'
                    . ($inputs === '' ? '' : '<div>' . $inputs . '</div>') . '</div>';
            }
        }

        return new \XoopsFormLabel($field->label, '<div class="mt-picture" role="group" aria-label="' . HtmlBuilder::escape($field->label) . '">' . $html . '</div>' . self::assets(), $name);
    }

    private static function stored(Record $record, string $name): string
    {
        $stored = $record->isNew() ? null : $record::helper()->getHandler($record::shortName())->get($record->id());

        return $stored instanceof Record ? (string) $stored->getVar($name, 'n') : '';
    }

    /** The image manager accepts letters only. */
    private static function target(string $name): string
    {
        return 'mtpicture' . strtr(bin2hex($name), '0123456789abcdef', 'abcdefghijklmnop');
    }

    /** Look and script, once on a page. */
    private static function assets(): string
    {
        static $isDone = false;
        if ($isDone) {
            return '';
        }
        $isDone = true;
        $noWindow = json_encode(_CO_MTOOLS_RECORD_PICTURE_WINDOW, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);

        return <<<HTML
            <style>
            .mt-picture-source { padding-block: .3rem; }
            .mt-picture-source > label, .mt-picture-source div label { cursor: pointer; }
            .mt-picture-source > div { display: grid; gap: .4rem; justify-items: start; padding: .3rem 0 .4rem 1.5rem; }
            .mt-picture-source:not(:has(> label input:checked)) > div { display: none; }
            .mt-picture img { max-block-size: 9rem; max-inline-size: 100%; border-radius: .3rem; }
            .mt-picture input:is([type=url], [type=file]) { box-sizing: border-box; inline-size: min(100%, 36rem); border: 1px solid #aab; border-radius: .3rem; padding: .25rem .5rem; }
            </style>
            <script>
            document.addEventListener('click', (event) => {
                const button = event.target.closest('[data-mt-images]');
                if (!button) return;
                const box = button.parentElement, field = box.querySelector('input'), shown = box.querySelector('[data-mt-chosen]');
                field.value = '';
                const child = window.open(button.dataset.mtImages, 'imgmanager', 'width=600,height=600,resizable=yes,scrollbars=yes');
                if (!child) { shown.textContent = {$noWindow}; return; }
                const wait = setInterval(() => {
                    if (field.value === '' && !child.closed) return;
                    clearInterval(wait);
                    if (field.value === '') return;
                    const id = field.value.match(/\\[img[^\\]]*\\bid=(\\d+)/i), address = field.value.match(/\\]([^\\[]+)\\[/);
                    const image = new Image();
                    image.alt = '';
                    image.src = id ? new URL('image.php?id=' + id[1], button.dataset.mtImages) : (address ? address[1].trim() : '');
                    shown.replaceChildren(image);
                    field.dispatchEvent(new Event('change', { bubbles: true }));
                }, 200);
            });
            document.addEventListener('change', (event) => {
                // Whoever chooses a file means it.
                const row = event.target.closest('.mt-picture-source > div')?.parentElement;
                if (row) row.querySelector('input[type=radio]').checked = true;
                // The browser checks an address only when it is used.
                event.target.closest('.mt-picture')?.querySelectorAll('input[type=url]').forEach((url) => {
                    url.disabled = !url.closest('.mt-picture-source').querySelector('input[type=radio]').checked;
                });
            });
            </script>
            HTML;
    }
}
