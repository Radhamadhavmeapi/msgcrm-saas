<?php

namespace App\Support\Uploads;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMNode;
use InvalidArgumentException;

/**
 * Allow-list SVG sanitizer for logos and favicons (served from our own origin, so an SVG with
 * script would be stored XSS). Removes: script/foreignObject/unknown elements, on* handlers,
 * javascript: values, external href/xlink:href, url(...) pointing outside the document,
 * @import, processing instructions (xml-stylesheet) and comments.
 * Rejects outright: DOCTYPE / entity declarations (XXE, billion laughs), non-SVG or broken XML.
 */
class SvgSanitizer
{
    private const ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textpath', 'title', 'desc', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask',
        'pattern', 'filter', 'image', 'style', 'marker',
        'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite', 'fedropshadow', 'feflood', 'fefunca', 'fefuncb',
        'fefuncg', 'fefuncr', 'fegaussianblur', 'femerge', 'femergenode', 'femorphology', 'feoffset',
    ];

    /** CSS / attribute values that can load or run something. url(#id) stays allowed. */
    private const DANGEROUS = '/javascript:|vbscript:|data:(?!image\/(png|jpe?g|gif|webp);base64,)|@import|expression\s*\(|url\s*\(\s*[\'"]?\s*(?!#)/i';

    /** @return array{0: string, 1: int} [clean SVG, number of things removed] */
    public static function clean(string $svg): array
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $svg)) {
            throw new InvalidArgumentException(__('SVG files with a DOCTYPE or entity declarations are not allowed. Export a plain SVG and try again.'));
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($svg, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $ok || ! $doc->documentElement || strtolower($doc->documentElement->localName) !== 'svg') {
            throw new InvalidArgumentException(__('This file is not a valid SVG image.'));
        }

        $removed = 0;
        self::walk($doc->documentElement, $removed);

        // Drop top-level processing instructions (xml-stylesheet can load external CSS) and comments.
        foreach (iterator_to_array($doc->childNodes) as $node) {
            if ($node !== $doc->documentElement) {
                $doc->removeChild($node);
                $removed++;
            }
        }

        return ['<?xml version="1.0" encoding="UTF-8"?>'."\n".$doc->saveXML($doc->documentElement)."\n", $removed];
    }

    private static function walk(DOMElement $el, int &$removed): void
    {
        foreach (iterator_to_array($el->attributes) as $attr) {
            /** @var DOMAttr $attr */
            if (self::badAttribute($el, $attr)) {
                $el->removeAttributeNode($attr);
                $removed++;
            }
        }

        foreach (iterator_to_array($el->childNodes) as $child) {
            /** @var DOMNode $child */
            if ($child instanceof DOMElement) {
                $name = strtolower($child->localName);
                $bad = ! in_array($name, self::ELEMENTS, true)
                    || ($name === 'style' && preg_match(self::DANGEROUS, $child->textContent));
                if ($bad) {
                    $el->removeChild($child);
                    $removed++;

                    continue;
                }
                self::walk($child, $removed);
            } elseif (in_array($child->nodeType, [XML_PI_NODE, XML_COMMENT_NODE], true)) {
                $el->removeChild($child);
                $removed++;
            }
        }
    }

    private static function badAttribute(DOMElement $el, DOMAttr $attr): bool
    {
        $name = strtolower($attr->localName);
        $value = trim($attr->value);

        if (str_starts_with($name, 'on') || $name === 'base') {
            return true; // event handlers, xml:base
        }
        if ($name === 'href') {
            // Same-document references only; <image> may embed a raster data: URI.
            return ! (str_starts_with($value, '#')
                || (strtolower($el->localName) === 'image' && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=\s]+$#', $value)));
        }

        return (bool) preg_match(self::DANGEROUS, $value);
    }
}
