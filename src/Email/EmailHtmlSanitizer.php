<?php

namespace Sovic\Cms\Email;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Strips email template HTML down to the allowed elements, unsafe attributes and URLs are removed.
 * Disallowed elements are unwrapped (text is kept), executable / embedded elements are removed with their content.
 */
class EmailHtmlSanitizer
{
    /**
     * Max image width in px, the email layout is 600px wide (templates/email/default.html.twig).
     */
    public const int MaxImageWidth = 600;

    /**
     * Allowed elements with their allowed attributes.
     */
    private const array AllowedElements = [
        'a' => ['class', 'href', 'rel', 'target', 'title'],
        'br' => [],
        'h1' => [],
        'h2' => [],
        'h3' => [],
        'h4' => [],
        'h5' => [],
        'h6' => [],
        'i' => [],
        'img' => ['alt', 'height', 'src', 'title', 'width'],
        'li' => [],
        'ol' => [],
        'p' => [],
        'strong' => [],
        'ul' => [],
        'div' => ['class', 'style'],
    ];

    /**
     * Elements renamed to an allowed element.
     */
    private const array RenamedElements = [
        'b' => 'strong',
        'em' => 'i',
    ];

    /**
     * Elements removed including their content.
     */
    private const array RemovedElements = [
        'base',
        'button',
        'embed',
        'form',
        'frame',
        'frameset',
        'head',
        'iframe',
        'input',
        'link',
        'math',
        'meta',
        'noscript',
        'object',
        'script',
        'select',
        'style',
        'svg',
        'template',
        'textarea',
        'title',
    ];

    /**
     * CSS properties allowed in a style attribute (sanitizeStyle()): spacing, colors, text and borders.
     * No url(), positioning or display tricks (remote resources, hidden content, overlays).
     */
    private const array AllowedStyleProperties = [
        'background-color',
        'border',
        'border-bottom',
        'border-color',
        'border-left',
        'border-radius',
        'border-right',
        'border-style',
        'border-top',
        'border-width',
        'color',
        'font-size',
        'font-style',
        'font-weight',
        'line-height',
        'margin',
        'margin-bottom',
        'margin-left',
        'margin-right',
        'margin-top',
        'max-width',
        'padding',
        'padding-bottom',
        'padding-left',
        'padding-right',
        'padding-top',
        'text-align',
        'text-decoration',
        'width',
    ];

    /**
     * CSS functions allowed in style values (colors only).
     */
    private const array AllowedStyleFunctions = [
        'hsl',
        'hsla',
        'rgb',
        'rgba',
    ];

    /**
     * Allowed link classes, used by the editor and EmailTheme (CTA button).
     */
    private const array AllowedLinkClasses = [
        'ext_link',
        'int_cta_link',
    ];

    private const string RootId = 'sovic-cms-email-root';

    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="utf-8"?><div id="' . self::RootId . '">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById(self::RootId);
        if ($root === null) {
            return '';
        }

        $this->sanitizeChildren($root);

        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }

        // libxml URL-encodes href / src, restore {placeholder} variables
        $result = preg_replace('/%7B([A-Za-z0-9_.-]+)%7D/', '{$1}', $result) ?? $result;
        // keep non-breaking spaces visible in the editor
        $result = str_replace("\u{00A0}", '&nbsp;', $result);

        return trim($result);
    }

    private function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMText) {
                continue;
            }
            if (!$node instanceof DOMElement) {
                // comments, processing instructions, CDATA
                $parent->removeChild($node);
                continue;
            }

            $tag = strtolower($node->tagName);
            if (in_array($tag, self::RemovedElements, true)) {
                $parent->removeChild($node);
                continue;
            }

            if (isset(self::RenamedElements[$tag])) {
                $node = $this->rename($node, self::RenamedElements[$tag]);
                $tag = self::RenamedElements[$tag];
            }

            $this->sanitizeChildren($node);

            if (!isset(self::AllowedElements[$tag])) {
                $this->unwrap($node);
                continue;
            }

            $this->sanitizeAttributes($node, $tag);
            if ($tag === 'img') {
                if (!$node->hasAttribute('src')) {
                    $parent->removeChild($node);
                    continue;
                }
                $this->limitImageSize($node);
            }
        }
    }

    private function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowed = self::AllowedElements[$tag];

        /** @var DOMNode[] $attributes */
        $attributes = iterator_to_array($element->attributes);
        foreach ($attributes as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = trim($attribute->nodeValue ?? '');
            if (!in_array($name, $allowed, true)) {
                $element->removeAttribute($attribute->nodeName);
                continue;
            }

            $sanitized = match ($name) {
                'class' => $this->sanitizeLinkClass($value),
                'style' => $this->sanitizeStyle($value),
                'href' => $this->isSafeUrl($value, true) ? $value : null,
                'src' => $this->isSafeUrl($value, false) ? $value : null,
                'target' => $value === '_blank' ? $value : null,
                'width', 'height' => preg_match('/^\d{1,4}$/', $value) === 1 ? $value : null,
                default => $value,
            };
            if ($sanitized === null || ($sanitized === '' && $name !== 'alt')) {
                $element->removeAttribute($attribute->nodeName);
            } elseif ($sanitized !== $attribute->nodeValue) {
                $element->setAttribute($attribute->nodeName, $sanitized);
            }
        }
    }

    private function sanitizeLinkClass(string $value): ?string
    {
        $classes = preg_split('/\s+/', $value) ?: [];
        $classes = array_values(array_intersect($classes, self::AllowedLinkClasses));

        return $classes ? implode(' ', array_unique($classes)) : null;
    }

    /**
     * Width over MaxImageWidth is reduced to it, height scaled to keep the aspect ratio. Outlook sizes images by
     * the attributes only, other clients also get max-width: 100% from EmailTheme.
     */
    private function limitImageSize(DOMElement $img): void
    {
        $width = (int) $img->getAttribute('width');
        if ($width <= self::MaxImageWidth) {
            return;
        }

        $height = (int) $img->getAttribute('height');
        $img->setAttribute('width', (string) self::MaxImageWidth);
        if ($height > 0) {
            $img->setAttribute('height', (string) max(1, (int) round($height * self::MaxImageWidth / $width)));
        }
    }

    /**
     * Keeps only allowed properties with plain values (keywords, lengths, colors), normalized as "prop: value".
     */
    private function sanitizeStyle(string $value): ?string
    {
        $declarations = [];
        foreach (explode(';', $value) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $property = strtolower(trim($parts[0]));
            $propertyValue = trim(preg_replace('/\s+/', ' ', $parts[1]) ?? '');
            if ($propertyValue === '' || !in_array($property, self::AllowedStyleProperties, true)) {
                continue;
            }
            // letters, digits, spaces and `.` `,` `%` `#` `-` `(` `)` only: no quotes, escapes, comments, url(...) etc.
            if (preg_match('/^[a-z0-9.,%#\s()-]+$/i', $propertyValue) !== 1) {
                continue;
            }
            preg_match_all('/([a-z-]+)\s*\(/i', $propertyValue, $functions);
            $disallowed = array_diff(array_map('strtolower', $functions[1]), self::AllowedStyleFunctions);
            if (!empty($disallowed)) {
                continue;
            }
            $declarations[$property] = $property . ': ' . $propertyValue;
        }

        return $declarations ? implode('; ', $declarations) : null;
    }

    private function isSafeUrl(string $url, bool $isLink): bool
    {
        if ($url === '') {
            return false;
        }
        // template variable, e.g. {link}
        if (str_starts_with($url, '{')) {
            return true;
        }

        // remove whitespace and control characters browsers ignore inside the scheme
        $normalized = strtolower(preg_replace('/[\x00-\x20]+/', '', $url) ?? '');
        if (preg_match('/^([a-z][a-z0-9+.-]*):/', $normalized, $matches) !== 1) {
            // relative URL
            return true;
        }

        $allowedSchemes = $isLink ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'];

        return in_array($matches[1], $allowedSchemes, true);
    }

    private function rename(DOMElement $element, string $tag): DOMElement
    {
        $renamed = $element->ownerDocument->createElement($tag);
        while ($element->firstChild !== null) {
            $renamed->appendChild($element->firstChild);
        }
        $element->parentNode?->replaceChild($renamed, $element);

        return $renamed;
    }

    private function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }
        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }
        $parent->removeChild($element);
    }
}
