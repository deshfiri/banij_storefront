<?php

namespace App\Support;

/**
 * A page written in Banij's editor, ready to show: each main heading gets an
 * anchor for the "On this page" list, and headings are numbered unless the
 * shop numbered them itself.
 *
 * Takes HTML already cleaned by {@see SafeHtml}, where a heading has no
 * attributes of its own.
 */
final class RichPage
{
    /**
     * @return array{html: string, toc: list<array{id: string, text: string}>, numbered: bool}
     */
    public static function prepare(string $html): array
    {
        $toc = [];

        $html = (string) preg_replace_callback('#<h2>(.*?)</h2>#su', static function (array $match) use (&$toc): string {
            $id = 'part-'.(count($toc) + 1);
            $text = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $toc[] = ['id' => $id, 'text' => $text];

            return '<h2 id="'.$id.'">'.$match[1].'</h2>';
        }, $html);

        // "1. Who we are", "২) ডেলিভারি": the shop numbered its own headings.
        $ownNumbers = array_filter($toc, static fn (array $entry): bool => preg_match('/^[\p{Nd}]+\s*[.):\-]/u', $entry['text']) === 1);

        return [
            'html' => $html,
            'toc' => count($toc) >= 2 ? $toc : [],
            'numbered' => count($toc) >= 2 && $ownNumbers === [],
        ];
    }
}
