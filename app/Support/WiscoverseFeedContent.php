<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

final class WiscoverseFeedContent
{
    private const ALLOWED_TAGS = [
        'p', 'div', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike',
        'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'a', 'span', 'sub', 'sup',
    ];

    private const BLOCKED_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript',
    ];

    public static function html(string $value, bool $formatted): string
    {
        if (!$formatted) {
            return nl2br(e($value));
        }

        $document = new DOMDocument();
        if (!$document->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$value.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return '';
        }

        $body = $document->getElementsByTagName('body')->item(0);
        return $body ? self::children($body) : '';
    }

    public static function text(string $html): string
    {
        $withBreaks = preg_replace('/<br\s*\/?>|<\/(?:p|div|h2|h3|h4|li|blockquote)>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\x{00A0}\x{200B}\x{FEFF}]/u', ' ', $text));
    }

    private static function children(DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $html .= e($child->nodeValue);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, self::BLOCKED_TAGS, true)) {
                continue;
            }
            $content = self::children($child);
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                $html .= $content;
                continue;
            }
            if ($tag === 'br') {
                $html .= '<br>';
                continue;
            }

            $attributes = '';
            if ($tag === 'a') {
                $href = trim($child->getAttribute('href'));
                if (!in_array(strtolower((string) parse_url($href, PHP_URL_SCHEME)), ['http', 'https'], true) || !parse_url($href, PHP_URL_HOST)) {
                    $html .= $content;
                    continue;
                }
                $attributes .= ' href="'.e($href).'" target="_blank" rel="noopener noreferrer"';
            }
            if (preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\s*(?:;|$)/i', $child->getAttribute('style'), $align)
                || preg_match('/^(left|center|right|justify)$/i', $child->getAttribute('align'), $align)) {
                $attributes .= ' style="text-align:'.strtolower($align[1]).'"';
            }
            $html .= '<'.$tag.$attributes.'>'.$content.'</'.$tag.'>';
        }

        return $html;
    }
}