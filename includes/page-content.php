<?php
/**
 * Visual page editor (Admin → Pages → Edit → Page Content).
 *
 * Page copy lives in the PHP templates (templates/{template}-body.php), not
 * the database. Rather than rewrite every template around content fields,
 * this works on the HTML a template renders:
 *
 *   1. pc_scan() walks the rendered HTML and finds each top-level <section>
 *      (plus the loose content between sections, like marquees), and inside
 *      each one its editable text and every <img>.
 *   2. The admin lists those per section beside a live preview. Publishing
 *      stores only what differs from the template in the page_content table,
 *      plus one "layout" row for hidden / reordered sections.
 *   3. When the page is served, page_content_apply() re-scans the template's
 *      output and splices the saved text, images and layout in. All other
 *      markup is left byte-for-byte as the template wrote it.
 *
 * Editable text comes in two shapes:
 *   - a block: an element holding text plus simple styled pieces, e.g.
 *     <h1>One <span class="grad">OS</span> with <span>AI</span></h1>. It is one
 *     field, "One [OS] with [AI]": each [bracketed] piece keeps the tag of the
 *     original styled piece at that position, and a new line is a <br>.
 *   - a run: any other piece of text, edited on its own.
 *
 * Links: words written as [words](https://… or /page) become a link, with
 * " new tab" before the closing bracket to open one ([words](/page new tab)); a
 * styled piece keeps its style inside one, [[OS]](/page). Text that already sits
 * in a link or button can't hold another; for a link, its address is edited
 * instead (an "l" item, keyed by section, original address and text).
 *
 * Each item is keyed by its section plus a hash of its original text (or, for
 * an image, its original file path). If a developer later changes that text in
 * the template, the saved edit simply stops matching and the new template copy
 * shows. Edits never land on the wrong element. Identical text repeated within
 * one section (e.g. a marquee duplicated for a seamless loop) is one field, so
 * every copy stays in step.
 *
 * Never edited here: the shared nav (<nav> is skipped) and footer (rendered by
 * layout-end.php, outside the template), <script>/<style>/<svg> contents, and
 * text that JavaScript builds at runtime.
 */

/** Elements whose contents are raw text up to their closing tag. */
const PC_RAW_TEXT_TAGS = ['script', 'style', 'textarea', 'title', 'xmp', 'iframe', 'noembed', 'noframes'];

/** Elements skipped wholesale, nesting-aware: shared nav, graphics, inert markup. */
const PC_SKIP_TAGS = ['nav', 'svg', 'math', 'template', 'noscript'];

const PC_VOID_TAGS = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];

/** Elements that best describe a piece of text, nearest first. */
const PC_LABEL_TAGS = [
    'h1' => 'Main heading', 'h2' => 'Heading', 'h3' => 'Subheading', 'h4' => 'Subheading',
    'h5' => 'Subheading', 'h6' => 'Subheading', 'p' => 'Paragraph', 'li' => 'List item',
    'a' => 'Link text', 'button' => 'Button text', 'label' => 'Label', 'blockquote' => 'Quote',
    'figcaption' => 'Caption', 'td' => 'Table cell', 'th' => 'Table heading', 'dt' => 'Term',
    'dd' => 'Description', 'summary' => 'Summary', 'option' => 'Option',
];

/** Elements that can be edited as one block field. */
const PC_BLOCK_TAGS = [
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'li', 'a', 'button', 'label', 'blockquote', 'figcaption',
    'td', 'th', 'dt', 'dd', 'summary', 'div', 'span', 'strong', 'em', 'b', 'i', 'small', 'q', 'cite', 'mark', 'u',
];

/** Styled pieces a block may contain (each holding plain text only). */
const PC_INLINE_TAGS = [
    'span', 'em', 'strong', 'b', 'i', 'u', 'mark', 'small', 'sup', 'sub', 'a', 'abbr', 'code',
    's', 'del', 'ins', 'q', 'cite', 'time', 'font',
];

const PC_IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
const PC_IMAGE_MAX_BYTES = 5 * 1024 * 1024;

/** Where a link may go: a web address, a page of this site, a #section, an email or a phone number. */
const PC_LINK_URL = '(?:https?:\/\/|\/|#|mailto:|tel:)[^\s()<>"\[\]]*';

/** [words](address) or [[styled words]](address new tab). page-editor.js has the same pattern. */
const PC_LINK_TOKEN = '\[(?:\[[^\[\]\n]+\]|[^\[\]\n]+)\]\(' . PC_LINK_URL . '(?: new tab)?\)';

/** Words shown in capitals in section names made from ids ("cta-mid" → "CTA Mid"). */
const PC_ACRONYMS = ['cta', 'faq', 'erp', 'crm', 'ai', 'os', 'hr', 'seo', 'ui', 'api', 'roi', 'kpi'];

function pc_is_alpha(string $c): bool
{
    return ($c >= 'a' && $c <= 'z') || ($c >= 'A' && $c <= 'Z');
}

/** Collapse whitespace and trim, the way a browser displays a text run. */
function pc_normalize(string $s): string
{
    $collapsed = preg_replace('/\s+/u', ' ', $s);
    return trim($collapsed ?? preg_replace('/\s+/', ' ', $s));
}

/** Normalise a block value typed by an editor: each line tidied, new lines kept as line breaks. */
function pc_normalize_block(string $s): string
{
    $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $s));
    return trim(implode("\n", array_map('pc_normalize', $lines)), "\n");
}

/** "about-drawlead" → "About Drawlead", "cta-mid" → "CTA Mid". */
function pc_humanize(string $id): string
{
    $words = preg_split('/[-_\s]+/', trim($id), -1, PREG_SPLIT_NO_EMPTY);
    return implode(' ', array_map(
        fn ($w) => in_array(strtolower($w), PC_ACRONYMS, true) ? strtoupper($w) : ucfirst($w),
        $words ?: []
    ));
}

/**
 * Index of the ">" closing the tag that starts at $from. Quotes only count when
 * they open an attribute value (follow "="), so a stray apostrophe can't make
 * the tag swallow the rest of the page.
 */
function pc_tag_end(string $html, int $from, int $len): int
{
    $i = $from;
    while ($i < $len) {
        $i += strcspn($html, "\"'>", $i);
        if ($i >= $len) {
            break;
        }
        $c = $html[$i];
        if ($c === '>') {
            return $i;
        }
        $j = $i - 1;
        while ($j > $from && strpos(" \t\n\r\f", $html[$j]) !== false) {
            $j--;
        }
        if ($html[$j] === '=') {
            $close = strpos($html, $c, $i + 1);
            if ($close === false) {
                return $len - 1;
            }
            $i = $close + 1;
        } else {
            $i++;
        }
    }
    return $len - 1;
}

/**
 * Attributes of one start tag, in order: name (lowercase), decoded value (null
 * for a bare attribute), and byte offsets of the whole "name=value" within $tag.
 */
function pc_parse_attrs(string $tag): array
{
    $attrs = [];
    if (!preg_match('/^<[a-zA-Z][^\s\/>]*/', $tag, $m)) {
        return $attrs;
    }
    $pos = strlen($m[0]);
    $len = strlen($tag);
    while ($pos < $len) {
        $pos += strspn($tag, " \t\n\r\f/", $pos);
        if ($pos >= $len || $tag[$pos] === '>') {
            break;
        }
        if (!preg_match('/\G([^\s"\'>\/=]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+))?/', $tag, $am, 0, $pos)) {
            $pos++;
            continue;
        }
        $value = null;
        if (isset($am[2]) && $am[2] !== '') {
            $raw = $am[2];
            if ($raw[0] === '"' || $raw[0] === "'") {
                $raw = substr($raw, 1, -1);
            }
            $value = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $attrs[] = ['name' => strtolower($am[1]), 'value' => $value, 'start' => $pos, 'end' => $pos + strlen($am[0])];
        $pos += strlen($am[0]);
    }
    return $attrs;
}

function pc_attr(array $attrs, string $name): ?string
{
    foreach ($attrs as $a) {
        if ($a['name'] === $name) {
            return $a['value'] ?? '';
        }
    }
    return null;
}

function pc_class_hint(string $name, string $class): string
{
    $first = $class !== '' ? (preg_split('/\s+/', $class)[0] ?? '') : '';
    return $name . ($first !== '' ? '.' . $first : '');
}

/** Image identity for matching: its path without the ?v= cache-buster asset_url() adds. */
function pc_image_path(string $src): string
{
    return str_starts_with($src, 'data:') ? $src : (string) preg_replace('/[?#].*$/s', '', $src);
}

function pc_text_hash(string $groupKey, string $text): string
{
    return substr(md5($groupKey . "\ntext\n" . $text), 0, 16);
}

function pc_block_hash(string $groupKey, string $text): string
{
    return substr(md5($groupKey . "\nblock\n" . $text), 0, 16);
}

function pc_image_hash(string $groupKey, string $path): string
{
    return substr(md5($groupKey . "\nimg\n" . $path), 0, 16);
}

/** A block's field value from its parts: text as-is, styled pieces in [brackets], <br> as a new line. */
function pc_block_display(array $parts): string
{
    $s = '';
    foreach ($parts as $p) {
        if ($p[0] === 't') {
            $s .= html_entity_decode($p[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } elseif ($p[0] === 'c') {
            $s .= '[' . html_entity_decode($p[2], ENT_QUOTES | ENT_HTML5, 'UTF-8') . ']';
        } else {
            $s .= "\x01";
        }
    }
    // Source line breaks are just spacing; only <br> (\x01) is a real new line.
    $s = (string) (preg_replace('/\s+/u', ' ', $s) ?? preg_replace('/\s+/', ' ', $s));
    $s = (string) preg_replace('/ *\x01 */', "\n", $s);
    return trim($s, " \n");
}

function pc_link_hash(string $groupKey, string $href, string $text): string
{
    return substr(md5($groupKey . "\nlink\n" . $href . "\n" . $text), 0, 16);
}

/** "address" or "address new tab" → [address, opens in a new tab]. */
function pc_link_parts(string $value): array
{
    $newTab = str_ends_with($value, ' new tab');
    return [$newTab ? substr($value, 0, -8) : $value, $newTab];
}

/** A start tag <a …> pointed at an edited address (see pc_link_parts()). */
function pc_link_tag(string $tag, string $value): string
{
    [$url, $newTab] = pc_link_parts($value);
    return pc_set_attrs($tag, [
        'href' => $url, 'target' => $newTab ? '_blank' : null, 'rel' => $newTab ? 'noopener' : null,
        // data-book opens the booking popup instead of following the address
        'data-book' => null, 'data-book-where' => null,
    ]);
}

/** One [words](address) token as a link; just the words where a link can't go. $inner is their HTML. */
function pc_inline_link(string $token, string $inner, bool $linkable): string
{
    [$url, $newTab] = pc_link_parts(substr($token, (int) strrpos($token, '](') + 2, -1));
    return $linkable
        ? '<a class="pc-link" href="' . h($url) . '"' . ($newTab ? ' target="_blank" rel="noopener"' : '') . '>' . $inner . '</a>'
        : $inner;
}

/** HTML for an edited text run: plain text, with [words](address) as links. */
function pc_text_html(string $value, bool $linkable): string
{
    $tokens = preg_split('/(' . PC_LINK_TOKEN . ')/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($tokens === false) {
        return h($value);
    }
    $out = '';
    foreach ($tokens as $i => $tok) {
        $out .= $i % 2 ? pc_inline_link($tok, h(substr($tok, 1, (int) strrpos($tok, '](') - 1)), $linkable) : h($tok);
    }
    return $out;
}

/** Inner HTML for a block from an edited value (see pc_block_display()). */
function pc_block_html(array $block, string $value): string
{
    $tokens = preg_split('/(' . PC_LINK_TOKEN . '|\[[^\[\]\n]*\]|\n)/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    if ($tokens === false) {
        $tokens = [$value];
    }
    $children = $block['children'];
    $count = count($children);
    $out = '';
    $k = 0;
    foreach ($tokens as $tok) {
        if (preg_match('/^' . PC_LINK_TOKEN . '$/u', $tok)) {
            $words = substr($tok, 1, (int) strrpos($tok, '](') - 1);
            if ($count > 0 && $words[0] === '[') {
                $c = $children[min($k, $count - 1)];
                $k++;
                $words = substr($words, 1, -1);
                // A piece that is a link itself takes the new address; links can't nest.
                $out .= preg_match('/^<a\s/i', $c['open'])
                    ? pc_link_tag($c['open'], substr($tok, (int) strrpos($tok, '](') + 2, -1)) . h($words) . $c['close']
                    : pc_inline_link($tok, $c['open'] . h($words) . $c['close'], $block['linkable']);
            } else {
                $out .= pc_inline_link($tok, h($words), $block['linkable']);
            }
        } elseif ($tok === "\n") {
            $out .= $block['br'] ?? '<br>';
        } elseif ($count > 0 && strlen($tok) >= 2 && $tok[0] === '[' && substr($tok, -1) === ']') {
            // More bracketed pieces than the template had reuse the last style.
            $c = $children[min($k, $count - 1)];
            $k++;
            $out .= $c['open'] . h(substr($tok, 1, -1)) . $c['close'];
        } else {
            $out .= h($tok);
        }
    }
    return $block['lead'] . $out . $block['trail'];
}

/**
 * Walk rendered template HTML and return every editable text run, text block
 * and image, grouped by section, with byte offsets for splicing.
 *
 * @return array{groups: array<string, array>, texts: list<array>, blocks: list<array>, images: list<array>, links: list<array>}
 */
function pc_scan(string $html): array
{
    $len = strlen($html);
    $groups = [];
    $texts = [];
    $blocks = [];
    $images = [];

    $stack = [];
    $seq = 0;
    $ownerParts = [];     // element seq => number of text runs inside it
    $sectionDepth = 0;
    $sectionCount = 0;
    $groupKey = null;     // null = loose content not yet given a group
    $lastSection = null;  // ['key', 'label'] of the most recent closed section

    // Loose content (between sections) is grouped as "Content after <section>".
    $ensureGroup = function () use (&$groupKey, &$groups, &$lastSection): string {
        if ($groupKey === null) {
            $groupKey = $lastSection ? 'after:' . $lastSection['key'] : 'top';
            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'key' => $groupKey, 'type' => 'loose',
                    'label' => $lastSection ? 'Content after ' . $lastSection['label'] : 'Top of page',
                    'anchor' => '', 'title' => '', 'title_seq' => null, 'title_done' => true,
                    'start' => null, 'end' => null,
                ];
            }
        }
        return $groupKey;
    };
    $complexTop = function () use (&$stack): void {
        if ($stack) {
            $stack[count($stack) - 1]['complex'] = true;
        }
    };

    // The link an item sits in (if any), and whether its words may hold links of their own.
    $linkInfo = function (array $chain): array {
        $anchor = null;
        $linkable = true;
        foreach ($chain as $el) {
            if ($el['name'] === 'a' || $el['name'] === 'button' || $el['name'] === 'option') {
                $linkable = false;
            }
            if ($el['name'] === 'a') {
                $anchor = ['start' => $el['open_start'], 'tag' => $el['open_tag']];
            }
        }
        return ['anchor' => $anchor, 'linkable' => $linkable];
    };

    $pos = 0;
    $textStart = 0;

    while (true) {
        $lt = $pos < $len ? strpos($html, '<', $pos) : false;
        $at = $lt === false ? $len : $lt;

        if ($lt !== false) {
            $next = $html[$lt + 1] ?? '';
            $isMarkup = pc_is_alpha($next) || $next === '!' || $next === '?'
                || ($next === '/' && pc_is_alpha($html[$lt + 2] ?? ''));
            if (!$isMarkup) {
                // A literal "<" in text — keep reading the same text run.
                $pos = $lt + 1;
                continue;
            }
        }

        // ── Text run between the previous markup and this one ──
        if ($at > $textStart) {
            $raw = substr($html, $textStart, $at - $textStart);
            if ($stack) {
                $stack[count($stack) - 1]['parts'][] = ['t', $raw];
            }
            if (strspn($raw, " \t\n\r\f") !== strlen($raw)) {
                $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $text = pc_normalize($decoded);
                // Needs a letter or digit (skips "→", "•"), and a lone letter is
                // one glyph of a letter-by-letter animation, not editable copy.
                if ($text !== '' && preg_match('/[\p{L}\p{N}]/u', $text) && !preg_match('/^\p{L}$/u', $text)) {
                    $gk = $ensureGroup();

                    $kind = 'Text';
                    $hint = '';
                    $headingSeq = null;
                    $ownerSeq = null;
                    for ($i = count($stack) - 1; $i >= 0; $i--) {
                        $el = $stack[$i];
                        if ($headingSeq === null && in_array($el['name'], ['h1', 'h2', 'h3'], true)) {
                            $headingSeq = $el['seq'];
                        }
                        if ($ownerSeq === null && array_key_exists($el['name'], PC_LABEL_TAGS)) {
                            $kind = PC_LABEL_TAGS[$el['name']];
                            $ownerSeq = $el['seq'];
                        }
                    }
                    if ($stack) {
                        $parent = $stack[count($stack) - 1];
                        $hint = pc_class_hint($parent['name'], $parent['class']);
                        $ownerSeq = $ownerSeq ?? $parent['seq'];
                    }
                    $part = 1;
                    if ($ownerSeq !== null) {
                        $part = $ownerParts[$ownerSeq] = ($ownerParts[$ownerSeq] ?? 0) + 1;
                    }

                    // The section's first h1–h3 doubles as its subtitle in the admin.
                    $g = &$groups[$gk];
                    if (!$g['title_done']) {
                        if ($headingSeq !== null && ($g['title_seq'] === null || $g['title_seq'] === $headingSeq)) {
                            $g['title'] = trim($g['title'] . ' ' . $text);
                            $g['title_seq'] = $headingSeq;
                        } elseif ($g['title_seq'] !== null) {
                            $g['title_done'] = true;
                        }
                    }
                    unset($g);

                    $texts[] = [
                        'type' => 'text',
                        'key' => 't' . pc_text_hash($gk, $text),
                        'group' => $gk,
                        'start' => $textStart,
                        'length' => $at - $textStart,
                        // surrounding whitespace is kept so inline spacing survives an edit
                        'lead' => substr($raw, 0, strlen($raw) - strlen(ltrim($raw))),
                        'trail' => substr($raw, strlen(rtrim($raw))),
                        'text' => $text,
                        'kind' => $kind,
                        'hint' => $hint,
                        'owner' => $ownerSeq,
                        'part' => $part,
                    ] + $linkInfo($stack);
                }
            }
        }

        if ($lt === false) {
            break;
        }

        // ── Markup at $lt ──
        if (substr_compare($html, '<!--', $lt, 4) === 0) {
            $end = strpos($html, '-->', $lt + 4);
            $pos = $end === false ? $len : $end + 3;
        } elseif ($html[$lt + 1] === '!' || $html[$lt + 1] === '?') {
            $end = strpos($html, '>', $lt);
            $pos = $end === false ? $len : $end + 1;
        } elseif ($html[$lt + 1] === '/') {
            preg_match('/\G<\/([a-zA-Z][^\s\/>]*)/', $html, $m, 0, $lt);
            $name = strtolower($m[1] ?? '');
            $end = strpos($html, '>', $lt);
            $pos = $end === false ? $len : $end + 1;

            if ($name === 'section' && $sectionDepth > 0) {
                $sectionDepth--;
                if ($sectionDepth === 0 && $groupKey !== null && isset($groups[$groupKey])) {
                    $groups[$groupKey]['end'] = $pos;
                    $lastSection = ['key' => $groupKey, 'label' => $groups[$groupKey]['label']];
                    $groupKey = null;
                }
            }

            $idx = null;
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i]['name'] === $name) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx !== null) {
                $el = $stack[$idx];
                if ($idx !== count($stack) - 1) {
                    $el['complex'] = true; // it had unclosed elements inside
                }
                array_splice($stack, $idx);

                $plain = !$el['complex'] && !$el['has_elem'];
                $inner = substr($html, $el['inner_start'], $lt - $el['inner_start']);

                // One field for "text + simple styled pieces" (see file header).
                if (!$el['complex'] && $el['has_elem'] && $el['all_inline'] && in_array($name, PC_BLOCK_TAGS, true)) {
                    $meaningful = 0;
                    $textParts = 0;
                    $singleChars = 0;
                    foreach ($el['parts'] as $p) {
                        if ($p[0] === 't') {
                            $textParts += trim($p[1]) !== '' ? 1 : 0;
                            $meaningful += trim($p[1]) !== '' ? 1 : 0;
                        } else {
                            $meaningful++;
                            if ($p[0] === 'c' && mb_strlen(trim(html_entity_decode($p[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')), 'UTF-8') <= 1) {
                                $singleChars++;
                            }
                        }
                    }
                    $display = pc_block_display($el['parts']);
                    $letterAnimation = count($el['children']) >= 3 && $singleChars * 2 >= count($el['children']);
                    // Needs some plain text of its own: "[Title][Subtitle]" with nothing
                    // between is two separate items, better as two fields.
                    if ($meaningful >= 2 && $textParts >= 1 && !$letterAnimation && preg_match('/[\p{L}\p{N}]/u', $display)) {
                        $gk = $ensureGroup();
                        $blocks[] = [
                            'type' => 'block',
                            'key' => 'b' . pc_block_hash($gk, $display),
                            'group' => $gk,
                            'start' => $el['open_start'],
                            'name_end' => $el['open_start'] + 1 + strlen($name),
                            'inner_start' => $el['inner_start'],
                            'inner_end' => $lt,
                            'lead' => substr($inner, 0, strlen($inner) - strlen(ltrim($inner))),
                            'trail' => substr($inner, strlen(rtrim($inner))),
                            'children' => $el['children'],
                            'br' => $el['br'],
                            'text' => $display,
                            'kind' => array_key_exists($name, PC_LABEL_TAGS) ? PC_LABEL_TAGS[$name] : 'Text',
                            'hint' => pc_class_hint($name, $el['class']),
                        ] + $linkInfo(array_merge($stack, [$el]));
                    }
                }

                // Tell the parent what it contains.
                if ($stack) {
                    $t = count($stack) - 1;
                    $stack[$t]['has_elem'] = true;
                    // An empty styled piece (a decorative cursor, a spacer) would show
                    // as a bare "[]" — leave such an element as separate runs.
                    if ($plain && in_array($name, PC_INLINE_TAGS, true) && trim($inner) !== '') {
                        $stack[$t]['children'][] = ['open' => $el['open_tag'], 'close' => substr($html, $lt, $pos - $lt), 'start' => $el['open_start'], 'inner' => $inner];
                        $stack[$t]['parts'][] = ['c', count($stack[$t]['children']) - 1, $inner];
                    } else {
                        $stack[$t]['all_inline'] = false;
                    }
                }
            }
        } else {
            $gt = pc_tag_end($html, $lt + 1, $len);
            $tag = substr($html, $lt, $gt - $lt + 1);
            $pos = $gt + 1;
            preg_match('/^<([a-zA-Z][^\s\/>]*)/', $tag, $m);
            $name = strtolower($m[1] ?? '');
            $selfClosing = substr($tag, -2) === '/>';

            if (in_array($name, PC_RAW_TEXT_TAGS, true)) {
                $complexTop();
                $close = stripos($html, '</' . $name, $pos);
                if ($close === false) {
                    $pos = $len;
                } else {
                    $end = strpos($html, '>', $close);
                    $pos = $end === false ? $len : $end + 1;
                }
            } elseif (in_array($name, PC_SKIP_TAGS, true)) {
                $complexTop();
                if (!$selfClosing) {
                    $depth = 1;
                    $p = $pos;
                    $re = '/<(\/?)' . preg_quote($name, '/') . '(?=[\s\/>])/i';
                    while ($depth > 0 && preg_match($re, $html, $sm, PREG_OFFSET_CAPTURE, $p)) {
                        $depth += $sm[1][0] === '/' ? -1 : 1;
                        $end = strpos($html, '>', $sm[0][1]);
                        $p = $end === false ? $len : $end + 1;
                    }
                    $pos = $depth > 0 ? $len : $p;
                }
            } else {
                $attrs = null;

                if ($name === 'section') {
                    $sectionDepth++;
                    if ($sectionDepth === 1) {
                        $sectionCount++;
                        $attrs = pc_parse_attrs($tag);
                        $id = trim((string) pc_attr($attrs, 'id'));
                        $key = 'section:' . ($id !== '' ? $id : '#' . $sectionCount);
                        if (isset($groups[$key])) {
                            $key .= '#' . $sectionCount;
                        }
                        $groups[$key] = [
                            'key' => $key, 'type' => 'section',
                            'label' => $id !== '' ? pc_humanize($id) : 'Section ' . $sectionCount,
                            'anchor' => $id, 'title' => '', 'title_seq' => null, 'title_done' => false,
                            'start' => $lt, 'end' => null,
                        ];
                        $groupKey = $key;
                    }
                }

                if ($name === 'img') {
                    $attrs = $attrs ?? pc_parse_attrs($tag);
                    $src = (string) pc_attr($attrs, 'src');
                    if ($src !== '') {
                        $gk = $ensureGroup();
                        $images[] = [
                            'hash' => pc_image_hash($gk, pc_image_path($src)),
                            'group' => $gk,
                            'start' => $lt,
                            'length' => strlen($tag),
                            'tag' => $tag,
                            'src' => $src,
                            'alt' => pc_normalize((string) pc_attr($attrs, 'alt')),
                        ];
                    }
                }

                if ($name === 'br') {
                    if ($stack) {
                        $t = count($stack) - 1;
                        $stack[$t]['has_elem'] = true;
                        $stack[$t]['parts'][] = ['br'];
                        $stack[$t]['br'] = $stack[$t]['br'] ?? $tag;
                    }
                } elseif ($selfClosing || in_array($name, PC_VOID_TAGS, true)) {
                    $complexTop(); // an image, input, etc. — not a plain text block
                } else {
                    $classAttr = '';
                    if (preg_match('/\sclass\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $cm)) {
                        $classAttr = trim(($cm[2] ?? '') !== '' ? $cm[2] : ($cm[3] ?? '') . ($cm[4] ?? ''));
                    }
                    $stack[] = [
                        'name' => $name, 'class' => $classAttr, 'seq' => ++$seq,
                        'open_start' => $lt, 'inner_start' => $pos, 'open_tag' => $tag,
                        'parts' => [], 'children' => [], 'br' => null,
                        'has_elem' => false, 'all_inline' => true, 'complex' => false,
                    ];
                }
            }
        }

        $textStart = $pos;
    }

    // A run inside a block is edited through that block, not on its own.
    if ($blocks) {
        $ranges = array_map(fn ($b) => [$b['inner_start'], $b['inner_end']], $blocks);
        $texts = array_values(array_filter($texts, function ($t) use ($ranges) {
            foreach ($ranges as [$s, $e]) {
                if ($t['start'] >= $s && $t['start'] < $e) {
                    return false;
                }
            }
            return true;
        }));
    }
    foreach ($texts as $i => $t) {
        $texts[$i]['parts'] = $t['owner'] !== null ? ($ownerParts[$t['owner']] ?? 1) : 1;
    }

    // Existing links whose address can be edited: the one an item sits in, listed
    // with the first item inside it, and any link among a block's styled pieces.
    $links = [];
    $seen = [];
    $items = array_merge($texts, $blocks);
    usort($items, fn ($a, $b) => $a['start'] <=> $b['start']);
    foreach ($items as $it) {
        $found = $it['anchor'] !== null ? [[$it['anchor']['start'], $it['anchor']['tag'], $it['text'], null]] : [];
        foreach ($it['children'] ?? [] as $c => $child) {
            if (preg_match('/^<a\s/i', $child['open'])) {
                $found[] = [$child['start'], $child['open'], pc_normalize(html_entity_decode($child['inner'], ENT_QUOTES | ENT_HTML5, 'UTF-8')), $c];
            }
        }
        foreach ($found as [$start, $tag, $text, $childIndex]) {
            $attrs = pc_parse_attrs($tag);
            $href = (string) pc_attr($attrs, 'href');
            if ($href === '' || isset($seen[$start])) {
                continue;
            }
            $seen[$start] = true;
            $links[] = [
                'hash' => pc_link_hash($it['group'], $href, $text),
                'group' => $it['group'], 'item' => $it['key'], 'child' => $childIndex, 'item_start' => $it['start'],
                'start' => $start, 'length' => strlen($tag), 'tag' => $tag, 'text' => $text,
                'book' => pc_attr($attrs, 'data-book') !== null,
                'href' => $href . (pc_attr($attrs, 'target') === '_blank' ? ' new tab' : ''),
            ];
        }
    }

    return ['groups' => $groups, 'texts' => $texts, 'blocks' => $blocks, 'images' => $images, 'links' => $links];
}

/**
 * Admin view of a scan: groups in page order, each with its unique text fields
 * (runs and blocks, in page order) and images, repeats counted not duplicated.
 * Every <section> is kept, even with nothing to edit, so it can be hidden or
 * moved; empty loose groups are dropped.
 */
function pc_sections(array $scan): array
{
    $sections = [];
    foreach ($scan['groups'] as $key => $g) {
        $sections[$key] = [
            'key' => $key, 'type' => $g['type'], 'label' => $g['label'], 'anchor' => $g['anchor'],
            'title' => $g['title'], 'texts' => [], 'images' => [],
        ];
    }
    $items = array_merge($scan['texts'], $scan['blocks']);
    usort($items, fn ($a, $b) => $a['start'] <=> $b['start']);
    foreach ($items as $t) {
        $s = &$sections[$t['group']]['texts'];
        if (isset($s[$t['key']])) {
            $s[$t['key']]['count']++;
        } else {
            $s[$t['key']] = $t + ['count' => 1, 'links' => []];
        }
        unset($s);
    }
    // "Explore Project" may be one text field on three buttons: each address is its own link.
    foreach ($scan['links'] as $l) {
        $sections[$l['group']]['texts'][$l['item']]['links'][$l['hash']] = $l;
    }
    foreach ($scan['images'] as $img) {
        $s = &$sections[$img['group']]['images'];
        if (isset($s[$img['hash']])) {
            $s[$img['hash']]['count']++;
        } else {
            $s[$img['hash']] = $img + ['count' => 1];
        }
        unset($s);
    }
    return array_filter($sections, fn ($s) => $s['type'] === 'section' || $s['texts'] || $s['images']);
}

/** Saved overrides for a page: item_key => value. Empty if migration 027 hasn't run. */
function page_content_overrides(PDO $pdo, int $pageId): array
{
    try {
        $stmt = $pdo->prepare('SELECT item_key, value FROM page_content WHERE page_id = ?');
        $stmt->execute([$pageId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * The saved section layout: order (section keys) and hidden (key => true),
 * limited to sections the template still has. Sections new to the template
 * keep their place relative to the ones around them at the end of the order.
 */
function pc_layout(array $overrides, array $sectionKeys): array
{
    $saved = json_decode((string) ($overrides['layout'] ?? ''), true);
    $known = array_flip($sectionKeys);
    $order = [];
    foreach ((array) ($saved['order'] ?? []) as $k) {
        if (is_string($k) && isset($known[$k]) && !in_array($k, $order, true)) {
            $order[] = $k;
        }
    }
    foreach ($sectionKeys as $k) {
        if (!in_array($k, $order, true)) {
            $order[] = $k;
        }
    }
    $hidden = [];
    foreach ((array) ($saved['hidden'] ?? []) as $k) {
        if (is_string($k) && isset($known[$k])) {
            $hidden[$k] = true;
        }
    }
    return ['order' => $order, 'hidden' => $hidden];
}

/** Set, replace or (with null) remove attributes of a start tag, keeping the rest as written. */
function pc_set_attrs(string $tag, array $changes): string
{
    $attrs = pc_parse_attrs($tag);
    preg_match('/^<[a-zA-Z][^\s\/>]*/', $tag, $m);
    $out = $m[0];
    $done = [];
    foreach ($attrs as $a) {
        if (array_key_exists($a['name'], $changes)) {
            if (!isset($done[$a['name']]) && $changes[$a['name']] !== null) {
                $out .= ' ' . $a['name'] . '="' . h($changes[$a['name']]) . '"';
            }
            $done[$a['name']] = true;
        } else {
            $out .= ' ' . substr($tag, $a['start'], $a['end'] - $a['start']);
        }
    }
    foreach ($changes as $name => $value) {
        if (!isset($done[$name]) && $value !== null) {
            $out .= ' ' . $name . '="' . h($value) . '"';
        }
    }
    return $out . (substr($tag, -2) === '/>' ? ' />' : '>');
}

/** Apply [start, length, replacement] edits (sorted by start, descending) that fall inside [$from, $to). */
function pc_splice_range(string $html, array $edits, int $from, int $to): string
{
    $out = substr($html, $from, $to - $from);
    foreach ($edits as [$start, $length, $replacement]) {
        if ($start >= $from && $start + $length <= $to) {
            $out = substr_replace($out, $replacement, $start - $from, $length);
        }
    }
    return $out;
}

/**
 * Apply a page's saved content edits and section layout to its rendered
 * template HTML. Returns the HTML untouched when nothing is saved, or if
 * anything goes wrong, so a bad edit can never take a page down.
 *
 * $preview (the admin's live preview, logged-in editors only) also tags every
 * editable item with data-pc-* attributes / <!--pc:key--> markers for the
 * editor's script, and leaves hiding and reordering to that script.
 */
function page_content_apply(PDO $pdo, int $pageId, string $html, bool $preview = false, ?array $overrides = null): string
{
    // $overrides: a version from the history to show instead of what's live.
    $overrides = $overrides ?? page_content_overrides($pdo, $pageId);
    if (!$overrides && !$preview) {
        return $html;
    }

    try {
        $scan = pc_scan($html);
        $edits = [];

        // New addresses for existing links. Not in the preview, where links don't open.
        $blockLinks = [];
        foreach ($preview ? [] : $scan['links'] as $l) {
            $value = $overrides['l' . $l['hash']] ?? null;
            if ($value === null) {
                continue;
            }
            if ($l['child'] !== null && isset($overrides[$l['item']])) {
                $blockLinks[$l['item_start']][$l['child']] = $value; // the whole block is rewritten below
            } else {
                $edits[] = [$l['start'], $l['length'], pc_link_tag($l['tag'], $value)];
            }
        }

        foreach ($scan['texts'] as $t) {
            $value = $overrides[$t['key']] ?? null;
            if ($preview) {
                $content = $value !== null ? pc_text_html($value, $t['linkable']) : substr($html, $t['start'] + strlen($t['lead']), $t['length'] - strlen($t['lead']) - strlen($t['trail']));
                $edits[] = [$t['start'], $t['length'], $t['lead'] . '<!--pc:' . $t['key'] . '-->' . $content . '<!--/pc-->' . $t['trail']];
            } elseif ($value !== null) {
                $edits[] = [$t['start'], $t['length'], $t['lead'] . pc_text_html($value, $t['linkable']) . $t['trail']];
            }
        }

        foreach ($scan['blocks'] as $b) {
            if (isset($overrides[$b['key']])) {
                foreach ($blockLinks[$b['start']] ?? [] as $c => $value) {
                    $b['children'][$c]['open'] = pc_link_tag($b['children'][$c]['open'], $value);
                }
                $edits[] = [$b['inner_start'], $b['inner_end'] - $b['inner_start'], pc_block_html($b, $overrides[$b['key']])];
            }
            if ($preview) {
                $edits[] = [$b['name_end'], 0, ' data-pc-block="' . h($b['key']) . '"'];
            }
        }

        foreach ($scan['images'] as $img) {
            $src = $overrides['i' . $img['hash']] ?? null;
            $alt = $overrides['a' . $img['hash']] ?? null;
            if ($src === null && $alt === null && !$preview) {
                continue;
            }
            $changes = [];
            if ($src !== null) {
                // A responsive srcset would win over the new src, so drop it.
                $changes = ['src' => $src, 'srcset' => null, 'sizes' => null];
                if (pc_attr(pc_parse_attrs($img['tag']), 'data-src') !== null) {
                    $changes['data-src'] = $src;
                }
            }
            if ($alt !== null) {
                $changes['alt'] = $alt;
            }
            if ($preview) {
                $changes['data-pc-img'] = $img['hash'];
            }
            $edits[] = [$img['start'], $img['length'], pc_set_attrs($img['tag'], $changes)];
        }

        $sections = array_values(array_filter($scan['groups'], fn ($g) => $g['type'] === 'section' && $g['end'] !== null));
        if ($preview) {
            foreach ($sections as $s) {
                $edits[] = [$s['start'] + strlen('<section'), 0, ' data-pc-section="' . h($s['key']) . '"'];
            }
        }

        usort($edits, fn ($a, $b) => $b[0] <=> $a[0]);

        $layout = pc_layout($overrides, array_column($sections, 'key'));
        $reordered = $layout['order'] !== array_column($sections, 'key');
        if ($preview || (!$reordered && !$layout['hidden'])) {
            return pc_splice_range($html, $edits, 0, strlen($html));
        }

        // Hidden and reordered sections: each section slot, in page order, gets
        // the section the layout puts there. Content between slots stays put.
        $byKey = array_column($sections, null, 'key');
        $out = '';
        $cursor = 0;
        foreach ($sections as $i => $slot) {
            $out .= pc_splice_range($html, $edits, $cursor, $slot['start']);
            $sec = $byKey[$layout['order'][$i]];
            $content = pc_splice_range($html, $edits, $sec['start'], $sec['end']);
            if (isset($layout['hidden'][$sec['key']])) {
                // Kept in the page (its scripts may look for it) but never shown.
                // The first style attribute wins, so this beats the section's own.
                $content = (string) preg_replace('/^<section\b/i', '<section hidden style="display:none !important"', $content, 1);
            }
            $out .= $content;
            $cursor = $slot['end'];
        }
        return $out . pc_splice_range($html, $edits, $cursor, strlen($html));
    } catch (Throwable $e) {
        error_log('page_content_apply(page ' . $pageId . '): ' . $e->getMessage());
        return $html;
    }
}

/** templates/{template}-body.php for a page row, or null if it has none. */
function pc_template_file(array $page): ?string
{
    $template = basename((string) ($page['template'] ?? ''));
    if ($template === '') {
        return null;
    }
    $file = __DIR__ . '/../templates/' . $template . '-body.php';
    return is_file($file) ? $file : null;
}

/**
 * Render a page's template body exactly as index.php's generic page route
 * does, for the admin to scan. Null if the page has no template or it fails.
 */
function pc_render_template(PDO $pdo, array $page): ?string
{
    $templateFile = pc_template_file($page);
    if ($templateFile === null) {
        return null;
    }

    $level = ob_get_level();
    ob_start();
    try {
        (static function (PDO $pdo, array $page, string $templateFile): void {
            $uri = $page['slug'];
            include $templateFile;
        })($pdo, $page, $templateFile);
        $html = (string) ob_get_clean();
    } catch (Throwable $e) {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
        error_log('pc_render_template(' . $templateFile . '): ' . $e->getMessage());
        $html = null;
    }

    // A template that can't resolve its content (e.g. an unknown industry
    // slug) sets a 404 status — that belongs to the public page, not the admin.
    if (!headers_sent()) {
        http_response_code(200);
    }
    return $html;
}

/**
 * Validate and store one uploaded replacement image.
 * @return array{path: string, error: string}  path is '' when nothing was uploaded
 */
function pc_store_upload(array $files, string $hash, int $pageId): array
{
    $err = $files['pc_img']['error'][$hash] ?? UPLOAD_ERR_NO_FILE;
    if ((int) $err === UPLOAD_ERR_NO_FILE) {
        return ['path' => '', 'error' => ''];
    }
    if ((int) $err !== UPLOAD_ERR_OK) {
        $tooBig = in_array((int) $err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        return ['path' => '', 'error' => $tooBig ? 'is larger than the server accepts.' : 'did not upload. Please try again.'];
    }

    $tmp = (string) ($files['pc_img']['tmp_name'][$hash] ?? '');
    $size = (int) ($files['pc_img']['size'][$hash] ?? 0);
    $mime = $tmp !== '' ? (string) @mime_content_type($tmp) : '';

    if (!array_key_exists($mime, PC_IMAGE_TYPES)) {
        return ['path' => '', 'error' => 'must be a JPG, PNG, WEBP, or GIF file.'];
    }
    if ($size > PC_IMAGE_MAX_BYTES) {
        return ['path' => '', 'error' => 'must be smaller than 5MB.'];
    }
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
    $filename = 'page-' . $pageId . '-' . bin2hex(random_bytes(5)) . '.' . PC_IMAGE_TYPES[$mime];
    if (!move_uploaded_file($tmp, UPLOAD_DIR . $filename)) {
        return ['path' => '', 'error' => 'could not be saved. Please try again.'];
    }
    return ['path' => UPLOAD_URL . $filename, 'error' => ''];
}

/**
 * Publish the editor's form for the whole page. Only fields the editor
 * changed are posted; anything not posted is left as it is. A text left empty,
 * or matching the template, removes its override so the template copy shows
 * again (same for alt text). Uploads are validated before anything is written.
 *
 * @return array{error: string, changed: int}
 */
function pc_save_page(PDO $pdo, int $pageId, array $sections, array $post, array $files): array
{
    $current = page_content_overrides($pdo, $pageId);
    $arr = fn (string $k) => is_array($post[$k] ?? null) ? $post[$k] : [];
    $postedTexts = $arr('pc_text');
    $postedAlts = $arr('pc_alt');
    $resets = $arr('pc_img_reset');
    $postedUrls = $arr('pc_img_url');
    $postedLinks = $arr('pc_link');

    foreach ($sections as $section) {
        foreach ($section['texts'] as $item) {
            foreach ($item['links'] as $hash => $link) {
                $value = pc_normalize((string) ($postedLinks[$hash] ?? ''));
                if ($value !== '' && $value !== $link['href'] && !preg_match('/^' . PC_LINK_URL . '(?: new tab)?$/u', $value)) {
                    return ['error' => 'The link for “' . mb_strimwidth($link['text'], 0, 60, '…', 'UTF-8') . '” in “' . $section['label'] . '” must be a web address (https://…), a page on this site (/about-us), an email or a phone number.', 'changed' => 0];
                }
            }
        }
    }

    // New image per slot: an uploaded file wins over a pasted URL (e.g. one
    // copied from Admin → Media).
    $uploads = [];
    foreach ($sections as $section) {
        $n = 0;
        foreach ($section['images'] as $hash => $img) {
            $n++;
            if (!empty($resets[$hash])) {
                continue;
            }
            $where = '“' . $section['label'] . '” image ' . $n;
            $up = pc_store_upload($files, (string) $hash, $pageId);
            if ($up['error'] !== '') {
                return ['error' => $where . ' ' . $up['error'], 'changed' => 0];
            }
            if ($up['path'] !== '') {
                $uploads[$hash] = $up['path'];
                continue;
            }
            $url = trim((string) ($postedUrls[$hash] ?? ''));
            if ($url !== '') {
                if (!preg_match('#^(https?://|/)\S+$#i', $url)) {
                    return ['error' => $where . ' URL must start with https:// or / (copy it from Admin → Media).', 'changed' => 0];
                }
                $uploads[$hash] = $url;
            }
        }
    }

    $upsert = $pdo->prepare(
        'INSERT INTO page_content (page_id, item_key, section_key, kind, original, value) VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE section_key = VALUES(section_key), kind = VALUES(kind),
         original = VALUES(original), value = VALUES(value)'
    );
    $delete = $pdo->prepare('DELETE FROM page_content WHERE page_id = ? AND item_key = ?');
    $changed = 0;
    $changes = []; // human-readable, for the version history

    $set = function (string $key, string $sectionKey, string $kind, string $original, ?string $value, string $label) use ($pageId, $current, $upsert, $delete, &$changed, &$changes): void {
        if ($value === null) {
            if (array_key_exists($key, $current)) {
                $delete->execute([$pageId, $key]);
                $changed++;
                $changes[] = $label;
            }
        } elseif (($current[$key] ?? null) !== $value) {
            $upsert->execute([$pageId, $key, $sectionKey, $kind, $original, $value]);
            $changed++;
            $changes[] = $label;
        }
    };

    foreach ($sections as $section) {
        foreach ($section['texts'] as $key => $item) {
            $key = (string) $key;
            foreach ($item['links'] as $hash => $link) {
                if (array_key_exists($hash, $postedLinks)) {
                    $value = pc_normalize((string) $postedLinks[$hash]);
                    $new = ($value === '' || $value === $link['href']) ? null : $value;
                    // kind 'text': the column only knows text and images
                    $set('l' . $hash, $section['key'], 'text', $link['href'], $new, $section['label'] . ' · link for “' . mb_strimwidth($link['text'], 0, 40, '…', 'UTF-8') . '”'
                        . ($new === null ? ' (back to original)' : ': ' . $new));
                }
            }
            if (!array_key_exists($key, $postedTexts)) {
                continue;
            }
            $value = $item['type'] === 'block'
                ? pc_normalize_block((string) $postedTexts[$key])
                : pc_normalize((string) $postedTexts[$key]);
            $new = ($value === '' || $value === $item['text']) ? null : $value;
            $set($key, $section['key'], 'text', $item['text'], $new, $section['label'] . ' · ' . $item['kind']
                . ($new === null ? ' (back to original)' : ': “' . mb_strimwidth(str_replace("\n", ' ', $new), 0, 60, '…', 'UTF-8') . '”'));
        }

        foreach ($section['images'] as $hash => $img) {
            if (!empty($resets[$hash])) {
                $set('i' . $hash, $section['key'], 'img_src', $img['src'], null, $section['label'] . ' · image restored to original');
            } elseif (isset($uploads[$hash])) {
                $set('i' . $hash, $section['key'], 'img_src', $img['src'], $uploads[$hash], $section['label'] . ' · image replaced');
            }
            if (array_key_exists($hash, $postedAlts)) {
                $alt = pc_normalize((string) $postedAlts[$hash]);
                $set('a' . $hash, $section['key'], 'img_alt', $img['alt'], ($alt === '' || $alt === $img['alt']) ? null : $alt, $section['label'] . ' · image alt text');
            }
        }
    }

    if (isset($post['pc_layout']) && is_string($post['pc_layout'])) {
        $sectionKeys = array_keys(array_filter($sections, fn ($s) => $s['type'] === 'section'));
        $layout = pc_layout(['layout' => $post['pc_layout']], $sectionKeys);
        $isDefault = $layout['order'] === $sectionKeys && !$layout['hidden'];
        $set('layout', '', 'text', '', $isDefault ? null : json_encode(
            ['order' => $layout['order'], 'hidden' => array_keys($layout['hidden'])],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ), pc_layout_change_label(pc_layout($current, $sectionKeys), $layout, $sections));
    }

    return ['error' => '', 'changed' => $changed, 'changes' => $changes];
}

/** What a section layout change did, for the history ("Hid Testimonials; Reordered sections"). */
function pc_layout_change_label(array $before, array $after, array $sections): string
{
    $name = fn ($k) => $sections[$k]['label'] ?? (string) $k;
    $parts = [];
    $hid = array_diff(array_keys($after['hidden']), array_keys($before['hidden']));
    $shown = array_diff(array_keys($before['hidden']), array_keys($after['hidden']));
    if ($hid) {
        $parts[] = 'Hid ' . implode(', ', array_map($name, $hid));
    }
    if ($shown) {
        $parts[] = 'Showed ' . implode(', ', array_map($name, $shown));
    }
    if ($before['order'] !== $after['order']) {
        $parts[] = 'Reordered sections';
    }
    return $parts ? implode('; ', $parts) : 'Section layout';
}

// ── Version history (page_content_versions, migration 028) ──────────────────
// Every Publish and Restore stores a full snapshot of the page's saved rows, so
// any earlier version can be previewed and restored. Restoring is itself a new
// version, so it can be undone the same way.

function pc_versions_ready(PDO $pdo): bool
{
    return migration_table_exists($pdo, 'page_content_versions');
}

/** A page's saved rows as [item_key, section_key, kind, original, value] lists: a version snapshot. */
function pc_snapshot_rows(PDO $pdo, int $pageId): array
{
    $stmt = $pdo->prepare('SELECT item_key, section_key, kind, original, value FROM page_content WHERE page_id = ? ORDER BY item_key');
    $stmt->execute([$pageId]);
    return array_map(
        fn ($r) => [(string) $r['item_key'], (string) $r['section_key'], (string) $r['kind'], (string) $r['original'], (string) $r['value']],
        $stmt->fetchAll()
    );
}

function pc_rows_to_overrides(array $rows): array
{
    $out = [];
    foreach ($rows as $r) {
        if (is_array($r) && isset($r[0], $r[4])) {
            $out[(string) $r[0]] = (string) $r[4];
        }
    }
    return $out;
}

function pc_record_version(PDO $pdo, int $pageId, ?array $user, string $action, string $summary, array $details, int $changed, array $rows): void
{
    $json = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    try {
        $pdo->prepare(
            'INSERT INTO page_content_versions (page_id, user_id, user_name, action, summary, details, changed, snapshot)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $pageId,
            isset($user['id']) ? (int) $user['id'] : null,
            mb_substr((string) ($user['name'] ?? ''), 0, 120, 'UTF-8'),
            $action,
            mb_strimwidth($summary, 0, 500, '…', 'UTF-8'),
            json_encode(array_values($details), $json),
            $changed,
            json_encode($rows, $json),
        ]);
    } catch (PDOException $e) {
        error_log('pc_record_version(page ' . $pageId . '): ' . $e->getMessage());
    }
}

/**
 * The first time a page with edits made before version history existed gets
 * a new version, keep its earlier state too so it can still be restored.
 */
function pc_ensure_baseline(PDO $pdo, int $pageId, array $beforeRows): void
{
    if (!$beforeRows) {
        return;
    }
    try {
        $has = $pdo->prepare('SELECT 1 FROM page_content_versions WHERE page_id = ? LIMIT 1');
        $has->execute([$pageId]);
        if (!$has->fetchColumn()) {
            pc_record_version($pdo, $pageId, null, 'baseline', 'Edits made before version history was turned on', [], count($beforeRows), $beforeRows);
        }
    } catch (PDOException $e) {
        error_log('pc_ensure_baseline(page ' . $pageId . '): ' . $e->getMessage());
    }
}

/** Record a Publish: a short summary, the full list of changes, and the resulting snapshot. */
function pc_record_publish(PDO $pdo, int $pageId, ?array $user, array $beforeRows, array $changes): void
{
    if (!pc_versions_ready($pdo)) {
        return;
    }
    pc_ensure_baseline($pdo, $pageId, $beforeRows);
    $first = array_slice($changes, 0, 3);
    $more = count($changes) - count($first);
    $summary = $first ? implode('; ', $first) . ($more > 0 ? ' and ' . $more . ' more' : '') : 'Published';
    pc_record_version($pdo, $pageId, $user, 'publish', $summary, $changes, count($changes), pc_snapshot_rows($pdo, $pageId));
}

/** Newest first, without the snapshots. Empty if migration 028 hasn't run. */
function pc_list_versions(PDO $pdo, int $pageId, int $limit = 60): array
{
    try {
        $stmt = $pdo->prepare(
            'SELECT id, user_name, action, summary, details, changed, created_at
             FROM page_content_versions WHERE page_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit)
        );
        $stmt->execute([$pageId]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * A version's snapshot. Version 0 is the original design (the template with
 * no edits). Null if the version doesn't exist for this page.
 *
 * @return array{rows: array, created_at: ?string}|null
 */
function pc_version_rows(PDO $pdo, int $pageId, int $versionId): ?array
{
    if ($versionId === 0) {
        return ['rows' => [], 'created_at' => null];
    }
    try {
        $stmt = $pdo->prepare('SELECT snapshot, created_at FROM page_content_versions WHERE id = ? AND page_id = ?');
        $stmt->execute([$versionId, $pageId]);
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        return null;
    }
    if (!$row) {
        return null;
    }
    $rows = json_decode((string) $row['snapshot'], true);
    return is_array($rows) ? ['rows' => $rows, 'created_at' => $row['created_at']] : null;
}

/** Make a version live again. Returns an error message, or '' on success. */
function pc_restore_version(PDO $pdo, int $pageId, int $versionId, ?array $user): string
{
    $version = pc_version_rows($pdo, $pageId, $versionId);
    if ($version === null) {
        return 'That version no longer exists.';
    }
    $label = $versionId === 0
        ? 'the original design'
        : 'the version from ' . date('M j, g:i A', strtotime((string) $version['created_at']));

    $beforeRows = pc_snapshot_rows($pdo, $pageId);
    $before = pc_rows_to_overrides($beforeRows);
    $after = pc_rows_to_overrides($version['rows']);
    $changed = 0;
    foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $k) {
        $changed += (($before[$k] ?? null) !== ($after[$k] ?? null)) ? 1 : 0;
    }
    if ($changed === 0) {
        return 'The live page already matches that version.';
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM page_content WHERE page_id = ?')->execute([$pageId]);
        $insert = $pdo->prepare('INSERT INTO page_content (page_id, item_key, section_key, kind, original, value) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($version['rows'] as $r) {
            if (is_array($r) && count($r) >= 5) {
                $insert->execute([$pageId, (string) $r[0], (string) $r[1], (string) $r[2], (string) $r[3], (string) $r[4]]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('pc_restore_version(page ' . $pageId . ', version ' . $versionId . '): ' . $e->getMessage());
        return 'Could not restore that version, so nothing was changed. Please try again.';
    }

    if (pc_versions_ready($pdo)) {
        pc_ensure_baseline($pdo, $pageId, $beforeRows);
        pc_record_version($pdo, $pageId, $user, 'restore', 'Restored ' . $label, [], $changed, pc_snapshot_rows($pdo, $pageId));
    }
    $pdo->prepare('UPDATE pages SET updated_at = NOW() WHERE id = ?')->execute([$pageId]);
    return '';
}
