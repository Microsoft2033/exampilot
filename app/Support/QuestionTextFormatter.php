<?php

namespace App\Support;

use DOMDocument;
use DOMNode;
use DOMText;
use Illuminate\Support\HtmlString;

final class QuestionTextFormatter
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'sub', 'sup', 'ul', 'ol', 'li',
        'blockquote', 'div', 'span', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'math', 'mrow', 'mi', 'mn', 'mo', 'mtext', 'mfrac', 'msqrt', 'mroot', 'msup',
        'msub', 'msubsup', 'mover', 'munder', 'munderover', 'mfenced', 'mtable', 'mtr',
        'mtd', 'mstyle', 'mspace', 'menclose', 'semantics',
    ];

    private const VOID_TAGS = ['br', 'mspace'];

    private const DROP_CONTENT_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'form', 'annotation', 'annotation-xml'];

    /** Return safe HTML while preserving MathML and readable text formatting. */
    public static function format(?string $content): HtmlString
    {
        if ($content === null || trim($content) === '') {
            return new HtmlString('');
        }

        $decoded = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (! preg_match('/<\s*[a-z][^>]*>/i', $decoded)) {
            return new HtmlString(nl2br(e($decoded)));
        }

        if (! class_exists(DOMDocument::class)) {
            $plainText = preg_replace('/\s+/u', ' ', strip_tags($decoded)) ?? strip_tags($decoded);

            return new HtmlString(nl2br(e($plainText)));
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div>'.$decoded.'</div>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorMode);

        $container = $document->getElementsByTagName('div')->item(0);
        if ($container === null) {
            return new HtmlString(e(strip_tags($decoded)));
        }

        $html = '';
        foreach ($container->childNodes as $child) {
            $html .= self::renderNode($child);
        }

        return new HtmlString($html);
    }

    private static function renderNode(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            $text = preg_replace('/\s+/u', ' ', $node->nodeValue ?? '') ?? '';

            return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        }

        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $tag = strtolower($node->nodeName);
        if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
            return '';
        }

        if (! in_array($tag, self::ALLOWED_TAGS, true)) {
            $children = '';
            foreach ($node->childNodes as $child) {
                $children .= self::renderNode($child);
            }

            return $children;
        }

        $attributes = self::safeAttributes($tag, $node);
        if ($tag === 'math') {
            $attributes .= ' xmlns="http://www.w3.org/1998/Math/MathML"';
        }

        $opening = '<'.$tag.$attributes.'>';
        if (in_array($tag, self::VOID_TAGS, true)) {
            return $opening;
        }

        $children = '';
        foreach ($node->childNodes as $child) {
            $children .= self::renderNode($child);
        }

        return $opening.$children.'</'.$tag.'>';
    }

    private static function safeAttributes(string $tag, DOMNode $node): string
    {
        if (! $node->hasAttributes()) {
            return '';
        }

        $allowed = match ($tag) {
            'math' => ['display'],
            'mo' => ['stretchy', 'fence', 'separator', 'lspace', 'rspace', 'largeop', 'movablelimits'],
            'mfrac' => ['linethickness', 'bevelled'],
            'mfenced' => ['open', 'close', 'separators'],
            'mtable' => ['align', 'rowalign', 'columnalign', 'columnspacing', 'rowspacing'],
            'mtd' => ['rowspan', 'columnspan'],
            'mstyle' => ['mathvariant', 'mathsize', 'displaystyle', 'scriptlevel'],
            'mspace' => ['width', 'height', 'depth'],
            'menclose' => ['notation'],
            default => [],
        };

        $attributes = '';
        foreach ($allowed as $name) {
            if ($node->attributes?->getNamedItem($name) !== null) {
                $value = $node->attributes->getNamedItem($name)->nodeValue ?? '';
                if (preg_match('/^[a-zA-Z0-9 _.,+\-]+$/', $value)) {
                    $attributes .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
                }
            }
        }

        return $attributes;
    }
}
