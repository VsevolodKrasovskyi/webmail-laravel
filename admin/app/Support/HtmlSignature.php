<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Cleans the HTML of a signature. It is pasted or typed by the user, ends up in mail sent to other people
 * and is shown in the webmail again, so only layout (tables included), formatting, links and images stay,
 * and of the inline styles only the harmless ones.
 */
class HtmlSignature
{
    private const ALLOWED = [
        'p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'a', 'ul', 'ol', 'li', 'blockquote',
        'h1', 'h2', 'h3', 'h4', 'hr', 'img', 'small', 'sub', 'sup', 'center',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th',
    ];

    /** Plain attributes and what their value may look like (the style attribute is cleaned separately). */
    private const ATTRIBUTES = [
        'width' => '/^\d{1,4}(px|%)?$/',
        'height' => '/^\d{1,4}(px|%)?$/',
        'border' => '/^\d{1,2}$/',
        'cellpadding' => '/^\d{1,3}$/',
        'cellspacing' => '/^\d{1,3}$/',
        'colspan' => '/^\d{1,2}$/',
        'rowspan' => '/^\d{1,2}$/',
        'align' => '/^(left|right|center|justify)$/i',
        'valign' => '/^(top|middle|bottom|baseline)$/i',
        'bgcolor' => '/^#?[0-9a-z]{3,20}$/i',
    ];

    /** Which of those each tag keeps. */
    private const TAG_ATTRIBUTES = [
        'table' => ['width', 'height', 'border', 'cellpadding', 'cellspacing', 'align', 'bgcolor'],
        'tr' => ['align', 'valign', 'bgcolor'],
        'td' => ['width', 'height', 'colspan', 'rowspan', 'align', 'valign', 'bgcolor'],
        'th' => ['width', 'height', 'colspan', 'rowspan', 'align', 'valign', 'bgcolor'],
        'p' => ['align'],
        'div' => ['align'],
        'img' => ['width', 'height'],
    ];

    /** Inline style properties that stay. Nothing that positions, loads a file or runs code. */
    private const SAFE_STYLE = [
        'color', 'background-color', 'background', 'font', 'font-family', 'font-size', 'font-weight', 'font-style',
        'text-decoration', 'text-align', 'vertical-align', 'line-height', 'letter-spacing', 'white-space',
        'width', 'height', 'max-width', 'min-width', 'max-height',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'border', 'border-top', 'border-right', 'border-bottom', 'border-left', 'border-collapse', 'border-spacing', 'border-radius',
        'display',
    ];

    /** Removed with everything inside. Other unknown tags are only unwrapped (their text stays). */
    private const DROPPED = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'link', 'meta', 'noscript', 'template', 'head', 'title'];

    public const MAX_LENGTH = 200_000;

    public static function clean(?string $html): ?string
    {
        $html = trim((string) $html);

        if ($html === '' || strlen($html) > self::MAX_LENGTH) {
            return null;
        }

        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="signature-root">'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();

        $root = $doc->getElementById('signature-root');

        if (! $root) {
            return null;
        }

        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        $out = trim($out);
        $hasText = trim(html_entity_decode(strip_tags($out), ENT_QUOTES | ENT_HTML5)) !== '';

        return $hasText || str_contains($out, '<img') ? $out : null;
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                if ($child->nodeType !== XML_TEXT_NODE) {
                    $node->removeChild($child); // comments, processing instructions
                }

                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROPPED, true)) {
                $node->removeChild($child);

                continue;
            }

            self::walk($child);

            if (! in_array($tag, self::ALLOWED, true)) {
                // Unknown tag: keep what is inside it.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            self::cleanAttributes($child, $tag);
        }
    }

    private static function cleanAttributes(DOMElement $element, string $tag): void
    {
        $keep = match ($tag) {
            'a' => ['href'],
            'img' => ['src', 'alt'],
            default => [],
        };
        $keep = [...$keep, ...(self::TAG_ATTRIBUTES[$tag] ?? []), 'style'];

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);

            if (! in_array($name, $keep, true)) {
                $element->removeAttribute($attribute->name);
            } elseif ($name === 'style') {
                $style = self::cleanStyle($attribute->value);
                $style === '' ? $element->removeAttribute('style') : $element->setAttribute('style', $style);
            } elseif (isset(self::ATTRIBUTES[$name]) && ! preg_match(self::ATTRIBUTES[$name], trim($attribute->value))) {
                $element->removeAttribute($attribute->name);
            }
        }

        if ($tag === 'a') {
            $href = trim($element->getAttribute('href'));

            if (! preg_match('#^(https?://|mailto:|tel:)#i', $href)) {
                $element->removeAttribute('href');
            } else {
                $element->setAttribute('rel', 'noopener noreferrer');
            }
        }

        if ($tag === 'img') {
            $src = trim($element->getAttribute('src'));

            if (! preg_match('#^(https?://|data:image/(png|jpe?g|gif|webp);base64,)#i', $src)) {
                $element->parentNode?->removeChild($element);
            }
        }
    }

    /** Only the listed properties, and no value that loads something or could be script. */
    private static function cleanStyle(string $style): string
    {
        $kept = [];

        foreach (explode(';', $style) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);

            if (! in_array($property, self::SAFE_STYLE, true) || $value === '' || strlen($value) > 200) {
                continue;
            }

            if (preg_match('/url\\s*\\(|expression|javascript|@import|behavior|[<>{}\\\\]|\\/\\*/i', $value)) {
                continue;
            }

            if ($property === 'display' && ! in_array(strtolower($value), ['block', 'inline', 'inline-block'], true)) {
                continue;
            }

            $kept[] = $property.':'.$value;
        }

        return implode(';', $kept);
    }
}
