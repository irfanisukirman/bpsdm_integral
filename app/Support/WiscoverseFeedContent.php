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
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption',
    ];

    private const BLOCKED_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript',
    ];

    public static function html(string $value, bool $formatted, array $imageSources = []): string
    {
        if (!$formatted) {
            return nl2br(e($value));
        }

        $document = new DOMDocument();
        if (!$document->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$value.'</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return '';
        }

        $body = $document->getElementsByTagName('body')->item(0);
        return $body ? self::children($body, $imageSources) : '';
    }

    public static function imageKeys(string $html): array
    {
        preg_match_all('/<img [^>]*data-inline-image="([^"]+)"/', $html, $matches);
        return array_values(array_unique($matches[1]));
    }
    public static function text(string $html): string
    {
        $withBreaks = preg_replace('/<br\s*\/?>|<\/(?:p|div|h2|h3|h4|li|blockquote|tr|td|th|caption)>/i', "\n", $html);
        $text = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\x{00A0}\x{200B}\x{FEFF}]/u', ' ', $text));
    }

    private static function children(DOMNode $node, array $imageSources): string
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
            if ($tag === 'img') {
                $key = $child->getAttribute('data-inline-image');
                if (isset($imageSources[$key])) {
                    $alt = mb_substr($child->getAttribute('alt'), 0, 255);
                    $html .= '<img src="'.e($imageSources[$key]).'" data-inline-image="'.e($key).'" alt="'.e($alt).'" loading="lazy">';
                }
                continue;
            }
            $content = self::children($child, $imageSources);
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
            if (in_array($tag, ['td', 'th'], true)) {
                foreach (['colspan', 'rowspan'] as $span) {
                    $size = filter_var($child->getAttribute($span), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>20]]);
                    if ($size !== false) {
                        $attributes .= ' '.$span.'="'.$size.'"';
                    }
                }
            }
            $html .= '<'.$tag.$attributes.'>'.$content.'</'.$tag.'>';
        }

        return $html;
    }
}