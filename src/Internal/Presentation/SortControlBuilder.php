<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Presentation;

use Xoops\Helpers\Utility\Data;

/** @internal Compatibility implementation detail; not part of the ModuleTools public API. */
final class SortControlBuilder
{
    public function build(
        string $requestUri,
        string $scriptName,
        int $start,
        string $currentOrder,
        string $currentSort,
        string $requestedSort,
    ): SortControlResult {
        $ascendingIcon  = $requestedSort === $currentSort && 'asc' === $currentOrder ? 'selasc.png' : 'asc.png';
        $descendingIcon = $requestedSort === $currentSort && 'desc' === $currentOrder ? 'seldesc.png' : 'desc.png';

        return new SortControlResult(
            formAction: $requestUri,
            ascendingUrl: self::url($scriptName, ['start' => $start], $requestedSort, 'asc'),
            descendingUrl: self::url($scriptName, ['start' => $start], $requestedSort, 'desc'),
            ascendingIcon: $ascendingIcon,
            descendingIcon: $descendingIcon,
        );
    }

    /** @param array<string, mixed> $parameters */
    public static function url(string $target, array $parameters, string $column, string $order): string
    {
        [$route, $fragment] = array_pad(explode('#', $target, 2), 2, null);
        [$path, $query] = array_pad(explode('?', $route, 2), 2, '');
        parse_str($query, $fixed);
        $parameters = array_replace($fixed, $parameters, ['sort' => $column, 'order' => $order]);
        return $path . '?' . Data::toQueryString($parameters)
            . ($fragment === null ? '' : '#' . $fragment);
    }
}
