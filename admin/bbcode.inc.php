<?php

declare(strict_types=1);

/**
 * PowerClan - PHP/MySQL Clan Portal
 * BB-Code-Leiste für News und Clanwar-Berichte
 *
 * Eine Knopfleiste über einem Textfeld schließt markierten Text in BB-Codes
 * ein und gibt den Fokus danach an das Textfeld zurück. News und
 * Clanwar-Berichte nutzen dasselbe Skript statt je einer eigenen Kopie.
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 * @link      https://github.com/schubertnico/PowerClan.git
 */

/**
 * Knopfleiste für ein Textfeld. Pro Seite höchstens eine Leiste, weil die
 * Knöpfe feste IDs tragen (#pcBbBold, #pcBbItalic, #pcBbUnderline,
 * #pcBbLink, #pcBbEmail).
 *
 * @param string $textareaId ID des Textfelds, in das eingefügt wird
 */
function pc_bbcode_toolbar(string $textareaId): string
{
    $buttons = [
        ['b', 'pcBbBold', '<strong>Fett</strong>'],
        ['i', 'pcBbItalic', '<em>Kursiv</em>'],
        ['u', 'pcBbUnderline', '<u>Unterstrichen</u>'],
        ['url', 'pcBbLink', 'Link'],
        ['email', 'pcBbEmail', 'E-Mail'],
    ];

    $html = '<div class="btn-group btn-group-sm mb-2 flex-wrap" role="group" aria-label="Text formatieren">';
    foreach ($buttons as [$tag, $id, $label]) {
        $html .= '<button type="button" id="' . $id . '" class="btn btn-outline-secondary"'
            . ' data-pc-bb="' . $tag . '" data-pc-target="' . e($textareaId) . '">' . $label . '</button>';
    }

    return $html . '</div>' . pc_bbcode_script();
}

/**
 * Hilfetext unter dem Textfeld.
 *
 * @param string $id ID des Hilfetexts (für aria-describedby)
 */
function pc_bbcode_help(string $id): string
{
    return '<div id="' . e($id) . '" class="form-text">'
        . 'Markiere Text und klicke auf einen Knopf, oder schreibe die BB-Codes selbst: '
        . '<code>[b]fett[/b]</code>, <code>[i]kursiv[/i]</code>, <code>[u]unterstrichen[/u]</code>, '
        . '<code>[url]https://…[/url]</code>, <code>[url=https://…]Linktext[/url]</code>, '
        . '<code>[email]name@example.org[/email]</code>. Enter erzeugt einen Zeilenumbruch.'
        . '</div>';
}

/**
 * Das Skript der Leiste. Es meldet sich nur einmal je Seite an
 * (window.pcBbReady), auch wenn es mehrfach ausgegeben wird.
 *
 * Link-Knopf: Ist der markierte Text keine Adresse, entsteht
 * [url=https://]Text[/url] und „https://“ ist markiert, damit man die
 * Adresse direkt eintippen kann. E-Mail-Knopf entsprechend.
 */
function pc_bbcode_script(): string
{
    return <<<'HTML'
        <script>
        window.pcBbReady || document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-pc-bb]');
            if (!button) {
                return;
            }
            var field = document.getElementById(button.getAttribute('data-pc-target'));
            if (!field) {
                return;
            }
            var tag = button.getAttribute('data-pc-bb');
            var start = field.selectionStart;
            var end = field.selectionEnd;
            var selected = field.value.substring(start, end);
            var open = '[' + tag + ']';
            var close = '[/' + tag + ']';
            var from = null;
            var to = null;

            if (tag === 'url' && selected !== '' && !/^\s*(https?:\/\/|www\.)\S+\s*$/i.test(selected)) {
                open = '[url=https://]';
                from = 5;
                to = 13;
            } else if (tag === 'email' && selected !== '' && selected.indexOf('@') === -1) {
                open = '[email=]';
                from = 7;
                to = 7;
            }

            var insert = open + selected + close;
            if (from === null) {
                from = selected === '' ? open.length : insert.length;
                to = from;
            }
            field.value = field.value.substring(0, start) + insert + field.value.substring(end);
            field.focus();
            field.setSelectionRange(start + from, start + to);
        });
        window.pcBbReady = true;
        </script>
        HTML;
}
