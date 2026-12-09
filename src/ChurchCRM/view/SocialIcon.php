<?php

namespace ChurchCRM\view;

use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Utils\InputUtils;

class SocialIcon
{
    /**
     * Networks shipped with their own brand asset. Font Awesome has no MAX
     * brand glyph, so the bundled logo stands in for an icon class.
     */
    private const LOGOS = [
        'max' => '/skin/icons/max.svg',
    ];

    /**
     * Icon markup for one social network: the bundled brand logo when the
     * network has one, otherwise the Font Awesome classes passed by the caller.
     *
     * @param string $iconClasses Font Awesome classes, used for networks without a bundled logo
     * @param array<string, string> $attributes extra attributes, e.g. ['class' => 'me-1', 'id' => 'social-icon-max']
     */
    public static function html(string $networkId, string $iconClasses, array $attributes = []): string
    {
        // .social-icon sizes a bundled logo exactly like the Font Awesome glyph
        // it replaces; the caller's classes are appended after it.
        $classes = trim('social-icon ' . ($attributes['class'] ?? ''));
        unset($attributes['class']);

        $extraAttributes = '';
        foreach ($attributes as $name => $value) {
            if ($value === '') {
                continue;
            }
            $extraAttributes .= ' ' . $name . '="' . InputUtils::escapeAttribute($value) . '"';
        }

        $logo = self::LOGOS[$networkId] ?? null;
        if ($logo !== null) {
            return '<img src="' . InputUtils::escapeAttribute(SystemURLs::getRootPath() . $logo) . '" alt="" aria-hidden="true"'
                . ' class="' . InputUtils::escapeAttribute($classes) . '"'
                . $extraAttributes
                . '>';
        }

        return '<i class="' . InputUtils::escapeAttribute(trim($iconClasses . ' ' . $classes)) . '" aria-hidden="true"' . $extraAttributes . '></i>';
    }
}
