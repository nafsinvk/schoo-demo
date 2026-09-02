<?php

namespace App\Core;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Cleans admin-written rich text into HTML that is safe to e-mail.
 *
 * Two problems to solve at once.
 *
 * Safety: the message body is typed by an admin and then sent to a parent and rendered
 * in the admin's own preview. Anything not on the allowlist below is dropped, so a
 * pasted <script>, an onclick, or a javascript: link cannot survive.
 *
 * E-mail clients: Outlook and Gmail ignore <style> blocks and most class-based CSS, so
 * the allowed tags get their styling written inline here. That means what the admin sees
 * in the preview is what the parent's mail client will actually render.
 *
 * Anything pasted from Word or a browser — <span style>, <font>, <div class>, MSO
 * comments — is unwrapped rather than deleted, so the words survive and the formatting
 * junk does not.
 */
class EmailHtml
{
    /** Tags kept, with the inline style each is given for e-mail. */
    private const ALLOWED = [
        'p'      => 'margin:0 0 12px;color:#495057;font-size:15px;line-height:1.6',
        'br'     => '',
        'strong' => 'font-weight:bold',
        'b'      => 'font-weight:bold',
        'em'     => 'font-style:italic',
        'i'      => 'font-style:italic',
        'u'      => 'text-decoration:underline',
        'ul'     => 'margin:0 0 12px;padding-left:22px;color:#495057;font-size:15px;line-height:1.6',
        'ol'     => 'margin:0 0 12px;padding-left:22px;color:#495057;font-size:15px;line-height:1.6',
        'li'     => 'margin:0 0 6px',
        'a'      => 'color:#14653F;text-decoration:underline',
        'h3'     => 'margin:0 0 10px;color:#212529;font-size:17px',
    ];

    /** Tags whose children are kept but whose own markup is thrown away. */
    private const UNWRAP = ['span', 'div', 'font', 'section', 'article', 'body', 'html', 'center', 'small'];

    /** Dropped outright, contents and all. */
    private const STRIP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input',
                           'button', 'link', 'meta', 'title', 'head', 'svg', 'video', 'audio'];

    /**
     * @param string $html Whatever the editor submitted.
     * @return string Sanitised, inline-styled HTML. Empty string if nothing survives.
     */
    public static function sanitize(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        // Word and Outlook wrap instructions in conditional comments; they are not markup
        // and DOMDocument would otherwise carry them straight through.
        $html = preg_replace('/<!--\[if[\s\S]*?<!\[endif\]-->/i', '', $html) ?? $html;
        $html = preg_replace('/<!--[\s\S]*?-->/', '', $html) ?? $html;

        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        // The meta charset keeps DOMDocument from reading UTF-8 as Latin-1 and mangling
        // any non-ASCII name in the message.
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="rsc-root">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('rsc-root')
            ?: (new DOMXPath($doc))->query('//div[@id="rsc-root"]')->item(0);

        if (!$root) {
            return '';
        }

        self::clean($root, $doc);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    /**
     * Plain text of the message, for the AltBody of the e-mail and for length checks.
     */
    public static function toText(string $html): string
    {
        $text = preg_replace('/<(br|\/p|\/li|\/h3)[^>]*>/i', "\n", $html) ?? $html;

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Walks a snapshot of the children, because the loop rewrites the live node list. */
    private static function clean(DOMNode $node, DOMDocument $doc): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                self::cleanElement($child, $doc);
            } elseif ($child->nodeType === XML_COMMENT_NODE) {
                $child->parentNode->removeChild($child);
            }
        }
    }

    private static function cleanElement(DOMElement $el, DOMDocument $doc): void
    {
        $tag = strtolower($el->nodeName);

        if (in_array($tag, self::STRIP, true)) {
            $el->parentNode->removeChild($el);
            return;
        }

        self::clean($el, $doc);   // depth first, so children are settled before unwrapping

        if (in_array($tag, self::UNWRAP, true) || !isset(self::ALLOWED[$tag])) {
            self::unwrap($el);
            return;
        }

        // Read what we intend to keep BEFORE stripping, or the strip destroys it.
        $href = $tag === 'a' ? $el->getAttribute('href') : '';

        // Every attribute goes, then the ones that earn their place come back. Doing it
        // this way means a new attribute nobody thought of is dropped by default.
        foreach (iterator_to_array($el->attributes ?? []) as $attr) {
            $el->removeAttribute($attr->nodeName);
        }

        if ($tag === 'a') {
            $href = self::safeHref($href);
            // A link with nowhere safe to go is still worth its text.
            if ($href === null) {
                self::unwrap($el);
                return;
            }
            $el->setAttribute('href', $href);
            $el->setAttribute('target', '_blank');
            $el->setAttribute('rel', 'noopener noreferrer');
        }

        if (self::ALLOWED[$tag] !== '') {
            $el->setAttribute('style', self::ALLOWED[$tag]);
        }
    }

    /** Replaces an element with its own children. */
    private static function unwrap(DOMElement $el): void
    {
        $parent = $el->parentNode;
        if (!$parent) {
            return;
        }
        while ($el->firstChild) {
            $parent->insertBefore($el->firstChild, $el);
        }
        $parent->removeChild($el);
    }

    /**
     * Only http, https and mailto survive. javascript:, data: and everything exotic are
     * rejected — this text is going to somebody else's mail client.
     */
    private static function safeHref(string $href): ?string
    {
        $href = trim($href);
        if ($href === '') {
            return null;
        }
        // Strip control characters first: "java\tscript:" is a real evasion.
        $probe = strtolower(preg_replace('/[\s\x00-\x1F]/', '', $href) ?? $href);

        if (str_starts_with($probe, 'http://') || str_starts_with($probe, 'https://') || str_starts_with($probe, 'mailto:')) {
            return $href;
        }

        return null;
    }
}
