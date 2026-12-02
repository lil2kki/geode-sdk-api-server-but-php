<?php

/**
 * Open Geode Index
 * Module: Support/Markdown
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function md($a = 'a', $line = false) {
    $html = render_markdown_safe($a);
    if (!$line) return $html;
    $html = preg_replace('#^<div class="geode-md-content">|</div>$#', '', trim($html));
    return preg_replace('#^<p>|</p>$#', '', trim($html));
}


/** Resolve a Geode color tag to a safe hexadecimal color. */
function geode_markdown_color_hex($tag) {
    $tag = strtolower((string)$tag);
    if ($tag === '/c') return null;
    if (!str_starts_with($tag, 'c')) return null;
    $value = substr($tag, 1);
    $colors = ['a'=>'9632ff','b'=>'4a52e1','c'=>'ffff96','d'=>'ff96ff','f'=>'96ffff','g'=>'40e348','j'=>'32c8ff','l'=>'60abef','o'=>'ffa54b','p'=>'ff00ff','r'=>'ff5a5a','s'=>'ffdc41','y'=>'ffff00'];
    if (strlen($value) === 1 && $value !== ' ') return $colors[$value] ?? 'ff0000';
    if ($value !== '' && ($value[0] === '-' || $value[0] === ' ')) {
        $hex = trim(substr($value, 1));
        $hex = ltrim($hex, '#');
        if (preg_match('/^[0-9a-f]{3}$/i', $hex)) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        if (preg_match('/^[0-9a-f]{6}$/i', $hex)) return strtolower($hex);
    }
    return null;
}


/** Apply Geode color tags without touching code blocks or HTML attributes. */
function geode_markdown_apply_colors($html) {
    $parts = preg_split('/(<\/?[a-z][^>]*>)/i', (string)$html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) return $html;
    $out = ''; $stack = []; $htmlDepth = 0; $codeDepth = 0;
    $closeColors = static function (&$out, &$stack, $minimumDepth = 0) {
        while ($stack && end($stack)['depth'] >= $minimumDepth) { $out .= '</span>'; array_pop($stack); }
    };
    foreach ($parts as $part) {
        if ($part === '') continue;
        if ($part[0] === '<' && preg_match('/^<(\/)?([a-z][a-z0-9]*)\b[^>]*>$/i', $part, $m)) {
            $closing = ($m[1] ?? '') === '/'; $tag = strtolower($m[2]);
            if ($closing) {
                if (in_array($tag, ['p','li','blockquote','td','th','h1','h2','h3','h4','h5','h6','pre'], true)) $closeColors($out, $stack, 0);
                else $closeColors($out, $stack, $htmlDepth);
                $out .= $part;
                if ($htmlDepth > 0) $htmlDepth--;
                if (in_array($tag, ['code','pre'], true) && $codeDepth > 0) $codeDepth--;
            } else {
                $out .= $part;
                if (in_array($tag, ['code','pre'], true)) $codeDepth++;
                if (!preg_match('/\/>$/', $part) && !in_array($tag, ['br','img','hr','input','meta','link','source','wbr'], true)) $htmlDepth++;
            }
            continue;
        }
        if ($codeDepth > 0) { $out .= $part; continue; }
        $out .= preg_replace_callback('/&lt;(\/c|c(?:-[^&<>]*|[ \t]+[^&<>]*|[a-z]))&gt;/i', static function ($m) use (&$stack, &$htmlDepth) {
            $tag = strtolower($m[1]);
            if ($tag === '/c') {
                if (!$stack) return '';
                array_pop($stack);
                return '</span>';
            }
            $hex = geode_markdown_color_hex($tag);
            if ($hex === null) return $m[0];
            $stack[] = ['depth' => $htmlDepth];
            return '<span class="geode-md-color" style="color:#' . $hex . '">';
        }, $part);
    }
    $closeColors($out, $stack, 0);
    return $out;
}


/** Apply source transforms while protecting fenced and inline code. */
function geode_markdown_transform_source($source, $callback) {
    $lines = preg_split('/(\r\n|\n|\r)/', $source, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($lines)) return $source;
    $out = ''; $fenceChar = ''; $fenceSize = 0;
    for ($i = 0; $i < count($lines); $i += 2) {
        $line = $lines[$i]; $ending = $lines[$i + 1] ?? '';
        if ($fenceChar !== '') {
            $out .= $line . $ending;
            if (preg_match('/^\s{0,3}' . preg_quote($fenceChar, '/') . '{' . $fenceSize . ',}\s*$/', $line)) { $fenceChar = ''; $fenceSize = 0; }
            continue;
        }
        if (preg_match('/^\s{0,3}(`{3,}|~{3,})/', $line, $fm)) {
            $fenceChar = $fm[1][0]; $fenceSize = strlen($fm[1]);
            $out .= $line . $ending;
            continue;
        }
        if (preg_match('/^(?: {4,}|\t)/', $line)) { $out .= $line . $ending; continue; }
        $codes = [];
        $protected = preg_replace_callback('/(`+)(.*?)\1(?!`)/', static function ($m) use (&$codes) {
            $key = 'GEODEMDCODESPAN' . count($codes) . 'TOKEN'; $codes[$key] = $m[0]; return $key;
        }, $line);
        $protected = $callback($protected);
        if ($codes) $protected = strtr($protected, $codes);
        $out .= $protected . $ending;
    }
    return $out;
}


/** Validate a URL used by raw Markdown HTML. Only navigation and passive media URLs are accepted. */
function geode_markdown_html_url($value, $kind = 'link') {
    $url = html_entity_decode(trim((string)$value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($url === '' || strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f\\\\<>"\'`]/', $url) || str_starts_with($url, '//')) return null;
    if (preg_match('/%(?:0[0-9a-f]|1[0-9a-f])/i', $url)) return null;

    if ($kind === 'link' && preg_match('/^mod:[A-Za-z0-9_.-]{1,160}$/i', $url)) return $url;
    if ($kind === 'link' && preg_match('/^(?:user|level):[0-9]{1,20}$/i', $url)) return $url;

    if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $match)) {
        $scheme = strtolower($match[1]);
        if (in_array($scheme, ['http', 'https'], true) || ($kind === 'link' && $scheme === 'ftp')) {
            $parts = parse_url($url);
            if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || filter_var($url, FILTER_VALIDATE_URL) === false) return null;
            return $url;
        }
        if ($kind === 'link' && $scheme === 'mailto' && filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL)) return $url;
        if ($kind === 'link' && $scheme === 'tel' && preg_match('/^tel:\+?[0-9(). -]{3,32}$/i', $url)) return $url;
        return null;
    }

    if ($kind === 'src' && ($url[0] === '#' || $url[0] === '?')) return null;
    if (str_contains($url, ':') && !preg_match('~^(?:\./|\.\./|/)~', $url)) return null;
    return $url;
}

/** Keep inline CSS deliberately small: formatting and sizing are useful, layout/code injection is not. */
function geode_markdown_html_style($style) {
    $allowed = [];
    foreach (explode(';', (string)$style) as $declaration) {
        if (!str_contains($declaration, ':')) continue;
        [$property, $value] = array_map('trim', explode(':', $declaration, 2));
        $property = strtolower($property);
        $value = trim($value);
        if ($value === '' || preg_match('/[\\\\<>"\'`{}@]/', $value) || stripos($value, 'url') !== false || stripos($value, 'expression') !== false) continue;
        $valid = false;
        $color = '(?:#[0-9a-f]{3,4}(?:[0-9a-f]{2,4})?|[a-z]{1,24}|(?:rgb|rgba|hsl|hsla)\([0-9.,%+\s\/]+\))';
        $length = '(?:0|[0-9]{1,4}(?:\.[0-9]{1,3})?(?:px|rem|em|%|vh|vw))';
        switch ($property) {
            case 'color': case 'background-color': case 'border-color':
                $valid = (bool)preg_match('/^' . $color . '$/i', $value);
                break;
            case 'font-size': case 'width': case 'height': case 'max-width': case 'max-height':
                $valid = (bool)preg_match('/^(?:' . $length . '|auto|none|min\(100%,\s*[0-9]{1,4}(?:\.[0-9]{1,3})?px\))$/i', $value);
                break;
            case 'margin': case 'margin-top': case 'margin-right': case 'margin-bottom': case 'margin-left':
            case 'padding': case 'padding-top': case 'padding-right': case 'padding-bottom': case 'padding-left':
                $valid = (bool)preg_match('/^' . $length . '(?:\s+' . $length . '){0,3}$/i', $value);
                break;
            case 'font-weight':
                $valid = (bool)preg_match('/^(?:normal|bold|bolder|lighter|[1-9]00)$/i', $value);
                break;
            case 'font-style':
                $valid = in_array(strtolower($value), ['normal', 'italic', 'oblique'], true);
                break;
            case 'text-align':
                $valid = in_array(strtolower($value), ['left', 'right', 'center', 'justify', 'start', 'end'], true);
                break;
            case 'text-decoration':
                $valid = (bool)preg_match('/^(?:none|underline|overline|line-through)(?:\s+(?:underline|overline|line-through))*$/i', $value);
                break;
            case 'vertical-align':
                $valid = in_array(strtolower($value), ['baseline', 'sub', 'super', 'top', 'middle', 'bottom', 'text-top', 'text-bottom'], true) || (bool)preg_match('/^' . $length . '$/i', $value);
                break;
            case 'white-space':
                $valid = in_array(strtolower($value), ['normal', 'nowrap', 'pre', 'pre-wrap', 'pre-line', 'break-spaces'], true);
                break;
            case 'display':
                $valid = in_array(strtolower($value), ['inline', 'inline-block', 'block'], true);
                break;
            case 'line-height':
                $valid = (bool)preg_match('/^(?:[0-9]+(?:\.[0-9]+)?|' . $length . ')$/i', $value);
                break;
            case 'opacity':
                $valid = (bool)preg_match('/^(?:0|1|0?\.[0-9]{1,2})$/', $value);
                break;
            case 'zoom':
                $valid = (bool)preg_match('/^(?:0?\.[1-9][0-9]*|[1-3](?:\.[0-9]+)?|4)$/', $value);
                break;
            case 'border-radius':
                $valid = (bool)preg_match('/^' . $length . '(?:\s+' . $length . '){0,3}$/i', $value);
                break;
        }
        if ($valid) $allowed[$property] = $value;
    }
    $result = [];
    foreach ($allowed as $property => $value) $result[] = $property . ':' . $value;
    return implode(';', $result);
}

/** Sanitize parser output with a tag/attribute allowlist. No DOM extension is required. */
function geode_markdown_sanitize_html($html) {
    $html = (string)$html;
    // Remove active-content containers before tokenising. Unclosed dangerous elements consume the rest.
    foreach (['script', 'style', 'object', 'svg', 'math', 'template', 'noscript', 'noembed', 'noframes'] as $blocked) {
        $html = preg_replace('~<\s*' . $blocked . '\b[^>]*>.*?(?:<\s*/\s*' . $blocked . '\s*>|$)~is', '', $html);
    }
    $allowedTags = array_fill_keys([
        'a','abbr','address','article','aside','b','bdi','bdo','blockquote','br','caption','center','cite','code','col','colgroup','dd','del','details','dfn','div','dl','dt','em','figcaption','figure','font','footer','h1','h2','h3','h4','h5','h6','header','hr','i','iframe','img','ins','kbd','li','main','mark','nav','ol','p','pre','q','rp','rt','ruby','s','samp','section','small','source','span','strike','strong','sub','summary','sup','table','tbody','td','tfoot','th','thead','time','tr','tt','u','ul','var','video','audio','wbr','input','track'
    ], true);
    $voidTags = array_fill_keys(['area','br','col','hr','img','input','source','track','wbr'], true);
    $globalAttrs = array_fill_keys(['class','title','lang','dir','style','role','aria-label','aria-hidden'], true);
    $tagAttrs = [
        'a'=>['href','target','rel'], 'abbr'=>[], 'blockquote'=>['cite'], 'q'=>['cite'],
        'img'=>['src','alt','width','height','loading','decoding','referrerpolicy'],
        'ol'=>['start','type','reversed'], 'ul'=>['type'], 'li'=>['value'],
        'td'=>['colspan','rowspan','align'], 'th'=>['colspan','rowspan','align','scope'],
        'col'=>['span','width'], 'colgroup'=>['span','width'], 'font'=>['color','size','face'],
        'time'=>['datetime'], 'del'=>['datetime','cite'], 'ins'=>['datetime','cite'],
        'video'=>['src','poster','width','height','controls','loop','muted','playsinline','preload'],
        'audio'=>['src','controls','loop','muted','preload'], 'source'=>['src','type','media'],
        'track'=>['src','kind','srclang','label','default'], 'input'=>['type','disabled','checked'],
        'iframe'=>['src','width','height','loading','referrerpolicy','allowfullscreen'], 'details'=>['open']
    ];
    $out = '';
    $stack = [];
    $length = strlen($html);
    for ($i = 0; $i < $length;) {
        $lt = strpos($html, '<', $i);
        if ($lt === false) { $out .= substr($html, $i); break; }
        $out .= substr($html, $i, $lt - $i);
        if (substr($html, $lt, 4) === '<!--') {
            $end = strpos($html, '-->', $lt + 4);
            $i = $end === false ? $length : $end + 3;
            continue;
        }
        $quote = null; $gt = null;
        for ($j = $lt + 1; $j < $length; $j++) {
            $char = $html[$j];
            if ($quote !== null) { if ($char === $quote) $quote = null; continue; }
            if ($char === '"' || $char === "'") { $quote = $char; continue; }
            if ($char === '>') { $gt = $j; break; }
        }
        if ($gt === null) { $out .= htmlspecialchars(substr($html, $lt), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); break; }
        $rawTag = substr($html, $lt, $gt - $lt + 1);
        if (!preg_match('/^<\s*(\/?)\s*([a-z][a-z0-9:-]*)\b(.*?)>$/is', $rawTag, $match)) {
            if (preg_match('/^<\s*[!?]/', $rawTag)) { $i = $gt + 1; continue; }
            $out .= '&lt;'; $i = $lt + 1; continue;
        }
        $closing = $match[1] === '/';
        $tag = strtolower($match[2]);
        $tail = $match[3] ?? '';
        $i = $gt + 1;
        if (!isset($allowedTags[$tag])) continue;
        if ($closing) {
            if (isset($voidTags[$tag])) continue;
            $stackIndex = array_search($tag, array_reverse($stack), true);
            if ($stackIndex === false) continue;
            while ($stack && end($stack) !== $tag) $out .= '</' . array_pop($stack) . '>';
            if ($stack) { array_pop($stack); $out .= '</' . $tag . '>'; }
            continue;
        }

        $attrs = [];
        if (preg_match_all('/([^\s=\/>"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/', $tail, $attrMatches, PREG_SET_ORDER)) {
            foreach ($attrMatches as $attrMatch) {
                $name = strtolower($attrMatch[1]);
                if (isset($attrs[$name]) || str_starts_with($name, 'on') || $name === 'xmlns' || $name === 'srcdoc') continue;
                $value = html_entity_decode($attrMatch[2] ?? $attrMatch[3] ?? $attrMatch[4] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (isset($globalAttrs[$name])) {
                    if ($name === 'class') {
                        $tokens = preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY);
                        $tokens = array_values(array_filter($tokens, static fn($v) => preg_match('/^(?:geode-md-[a-zA-Z0-9_-]{1,48}|language-[a-zA-Z0-9_-]{1,48}|hljs)$/', $v)));
                        if ($tokens) $attrs[$name] = implode(' ', array_unique($tokens));
                    } elseif ($name === 'dir') {
                        if (in_array(strtolower($value), ['ltr','rtl','auto'], true)) $attrs[$name] = strtolower($value);
                    } elseif ($name === 'aria-hidden') {
                        if (in_array(strtolower($value), ['true','false'], true)) $attrs[$name] = strtolower($value);
                    } elseif ($name === 'role') {
                        if (preg_match('/^(?:note|img|presentation|list|listitem|table|row|cell|columnheader|rowheader|heading|group|term|definition)$/i', $value)) $attrs[$name] = strtolower($value);
                    } elseif ($name === 'style') {
                        $safeStyle = geode_markdown_html_style($value);
                        if ($safeStyle !== '') $attrs[$name] = $safeStyle;
                    } elseif (in_array($name, ['title','lang','aria-label'], true) && strlen($value) <= 512) {
                        $attrs[$name] = $value;
                    }
                    continue;
                }
                if (!in_array($name, $tagAttrs[$tag] ?? [], true)) continue;
                switch ($name) {
                    case 'href':
                        $safe = geode_markdown_html_url($value, 'link');
                        if ($safe === null) break;
                        if (preg_match('/^mod:([A-Za-z0-9_.-]{1,160})$/i', $safe, $m)) $safe = '/ui/mod/' . rawurlencode($m[1]);
                        elseif (preg_match('/^user:(\d+)$/i', $safe, $m)) $safe = 'https://gdbrowser.com/u/' . rawurlencode($m[1]);
                        elseif (preg_match('/^level:(\d+)$/i', $safe, $m)) $safe = 'https://gdbrowser.com/' . rawurlencode($m[1]);
                        $attrs['href'] = $safe;
                        break;
                    case 'src': case 'poster': case 'cite':
                        $safe = geode_markdown_html_url($value, $name === 'cite' ? 'link' : 'src');
                        if ($safe !== null) $attrs[$name] = $safe;
                        break;
                    case 'target':
                        if (in_array(strtolower($value), ['_blank','_self'], true)) $attrs[$name] = strtolower($value);
                        break;
                    case 'rel':
                        $attrs[$name] = 'nofollow noopener noreferrer';
                        break;
                    case 'width': case 'height':
                        if (preg_match('/^(?:[1-9][0-9]{0,3}|100%)$/', $value)) $attrs[$name] = $value;
                        break;
                    case 'colspan': case 'rowspan': case 'span': case 'start': case 'value':
                        if (preg_match('/^[1-9][0-9]{0,3}$/', $value)) $attrs[$name] = $value;
                        break;
                    case 'align':
                        if (in_array(strtolower($value), ['left','right','center','justify'], true)) $attrs[$name] = strtolower($value);
                        break;
                    case 'scope':
                        if (in_array(strtolower($value), ['row','col','rowgroup','colgroup'], true)) $attrs[$name] = strtolower($value);
                        break;
                    case 'type':
                        if ($tag === 'input' && strtolower($value) !== 'checkbox') break;
                        if ($tag === 'ol' && !in_array($value, ['1','a','A','i','I'], true)) break;
                        if ($tag === 'source' && preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~i', $value)) $attrs[$name] = strtolower($value);
                        elseif ($tag === 'input' && strtolower($value) === 'checkbox') $attrs[$name] = 'checkbox';
                        elseif ($tag === 'ol') $attrs[$name] = $value;
                        break;
                    case 'loading':
                        if (in_array(strtolower($value), ['lazy','eager'], true)) $attrs[$name] = strtolower($value);
                        break;
                    case 'decoding':
                        if (in_array(strtolower($value), ['async','sync','auto'], true)) $attrs[$name] = strtolower($value);
                        break;
                    case 'referrerpolicy':
                        if (in_array(strtolower($value), ['no-referrer','same-origin','strict-origin','strict-origin-when-cross-origin'], true)) $attrs[$name] = strtolower($value);
                        break;
                    case 'preload':
                        if (in_array(strtolower($value), ['none','metadata'], true)) $attrs[$name] = strtolower($value);
                        break;
                    case 'kind':
                        if (in_array(strtolower($value), ['subtitles','captions','descriptions','chapters','metadata'], true)) $attrs[$name] = strtolower($value);
                        break;
                    case 'media':
                        if (preg_match('/^[a-z0-9 :(),.-]{1,120}$/i', $value)) $attrs[$name] = $value;
                        break;
                    case 'srclang':
                        if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/i', $value)) $attrs[$name] = strtolower($value);
                        break;
                    case 'label': case 'alt': case 'face':
                        if (strlen($value) <= 512) $attrs[$name] = $value;
                        break;
                    case 'color':
                        if (preg_match('/^(?:#[0-9a-f]{3,6}|[a-z]{1,24})$/i', $value)) $attrs[$name] = $value;
                        break;
                    case 'size':
                        if (preg_match('/^[1-7]$/', $value)) $attrs[$name] = $value;
                        break;
                    case 'datetime':
                        if (preg_match('/^[0-9TtZz:+. -]{1,64}$/', $value)) $attrs[$name] = $value;
                        break;
                    case 'disabled': case 'checked': case 'controls': case 'loop': case 'muted': case 'playsinline': case 'reversed': case 'default': case 'open': case 'allowfullscreen':
                        $attrs[$name] = true;
                        break;
                }
            }
        }

        if ($tag === 'img') {
            if (empty($attrs['src'])) continue;
            if (!isset($attrs['alt'])) $attrs['alt'] = '';
            $attrs['loading'] = 'lazy'; $attrs['decoding'] = 'async'; $attrs['referrerpolicy'] = 'no-referrer';
        } elseif ($tag === 'input') {
            if (($attrs['type'] ?? '') !== 'checkbox' || !isset($attrs['disabled'])) continue;
        } elseif ($tag === 'video' || $tag === 'audio') {
            $attrs['controls'] = true;
            $attrs['preload'] = $attrs['preload'] ?? 'metadata';
            if ($tag === 'video') $attrs['playsinline'] = true;
        } elseif ($tag === 'iframe') {
            $embed = $attrs['src'] ?? '';
            $parts = parse_url($embed);
            $host = strtolower((string)($parts['host'] ?? ''));
            $path = (string)($parts['path'] ?? '');
            $validEmbed = ($parts['scheme'] ?? '') === 'https'
                && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['port'])
                && (($host === 'www.youtube-nocookie.com' && preg_match('~^/embed/[A-Za-z0-9_-]{11}$~', $path))
                    || ($host === 'www.youtube.com' && preg_match('~^/embed/[A-Za-z0-9_-]{11}$~', $path))
                    || ($host === 'player.vimeo.com' && preg_match('~^/video/[0-9]+$~', $path)));
            if (!$validEmbed) continue;
            $query = [];
            parse_str((string)($parts['query'] ?? ''), $rawQuery);
            if ($host === 'player.vimeo.com') {
                if (isset($rawQuery['h']) && preg_match('/^[A-Za-z0-9]{6,40}$/', (string)$rawQuery['h'])) $query['h'] = (string)$rawQuery['h'];
            } else {
                foreach (['start','end'] as $key) {
                    if (isset($rawQuery[$key]) && preg_match('/^[0-9]{1,6}$/', (string)$rawQuery[$key])) $query[$key] = (string)$rawQuery[$key];
                }
                foreach (['rel','controls','playsinline'] as $key) {
                    if (isset($rawQuery[$key]) && in_array((string)$rawQuery[$key], ['0','1'], true)) $query[$key] = (string)$rawQuery[$key];
                }
            }
            $attrs['src'] = 'https://' . $host . $path . ($query ? '?' . http_build_query($query) : '');
            $attrs['sandbox'] = 'allow-scripts allow-same-origin allow-presentation';
            $attrs['allow'] = 'fullscreen; picture-in-picture';
            $attrs['allowfullscreen'] = true;
            $attrs['loading'] = 'lazy';
            $attrs['referrerpolicy'] = 'no-referrer';
            $attrs['title'] = $attrs['title'] ?? 'Embedded media';
        } elseif ($tag === 'a' && isset($attrs['href'])) {
            if (preg_match('~^https?://~i', $attrs['href']) && !isset($attrs['target'])) $attrs['target'] = '_blank';
            if (($attrs['target'] ?? '') === '_blank') $attrs['rel'] = 'nofollow noopener noreferrer';
        }

        $out .= '<' . $tag;
        foreach ($attrs as $name => $value) {
            if ($value === true) $out .= ' ' . $name;
            else $out .= ' ' . $name . '="' . htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }
        $out .= '>';
        if (!isset($voidTags[$tag])) $stack[] = $tag;
    }
    while ($stack) $out .= '</' . array_pop($stack) . '>';
    return $out;
}

/** Render Geode-flavoured Markdown with a sanitised HTML subset. */
function render_markdown_safe($source, $allow_tables = true) {
    $source = is_scalar($source) ? clean_utf8((string)$source) : '';
    if (strlen($source) > 12000) $source = substr($source, 0, 12000);
    if (!class_exists('Parsedown')) {
        foreach ([APP_ROOT . '/Parsedown.php', APP_ROOT . '/Parsedown (2).php'] as $parserFile) {
            if (is_file($parserFile)) { require_once $parserFile; if (class_exists('Parsedown')) break; }
        }
    }
    if (!class_exists('Parsedown')) return '<div class="geode-md-content">' . nl2br(htmlspecialchars($source, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</div>';

    $tables = [];
    if ($allow_tables) {
        $lines = preg_split('/\r\n|\n|\r/', $source);
        $out = []; $inFence = false; $fenceChar = ''; $fenceSize = 0;
        $splitCells = static function ($line) {
            $line = trim($line);
            if (str_starts_with($line, '|')) $line = substr($line, 1);
            if (str_ends_with($line, '|')) $line = substr($line, 0, -1);
            $cells = []; $buffer = ''; $codeTicks = 0; $length = strlen($line);
            for ($pos = 0; $pos < $length;) {
                if ($line[$pos] === '`') {
                    $run = 1; while ($pos + $run < $length && $line[$pos + $run] === '`') $run++;
                    $buffer .= str_repeat('`', $run);
                    if ($codeTicks === 0) $codeTicks = $run; elseif ($codeTicks === $run) $codeTicks = 0;
                    $pos += $run; continue;
                }
                if ($line[$pos] === '|' && $codeTicks === 0) {
                    $slashes = 0; for ($j = strlen($buffer) - 1; $j >= 0 && $buffer[$j] === '\\'; $j--) $slashes++;
                    if ($slashes % 2 === 1) { $buffer = substr($buffer, 0, -1) . '|'; $pos++; continue; }
                    $cells[] = trim($buffer); $buffer = ''; $pos++; continue;
                }
                $buffer .= $line[$pos++];
            }
            $cells[] = trim($buffer);
            return array_map(static fn($v) => str_replace('\\|', '|', $v), $cells);
        };
        for ($i = 0; $i < count($lines);) {
            $line = $lines[$i];
            if (preg_match('/^\s{0,3}(`{3,}|~{3,})/', $line, $fm)) {
                if (!$inFence) { $inFence = true; $fenceChar = $fm[1][0]; $fenceSize = strlen($fm[1]); }
                elseif ($fm[1][0] === $fenceChar && strlen($fm[1]) >= $fenceSize) $inFence = false;
                $out[] = $line; $i++; continue;
            }
            if ($inFence || preg_match('/^(?: {4,}|\t)/', $line)) { $out[] = $line; $i++; continue; }
            $separator = $i + 1 < count($lines) && preg_match('/^\s*\|?\s*:?-{3,}:?\s*(?:\|\s*:?-{3,}:?\s*)*\|?\s*$/', $lines[$i + 1]);
            if ($separator && strpos($line, '|') !== false) {
                $heads = $splitCells($line); $aligns = [];
                foreach ($splitCells($lines[$i + 1]) as $v) $aligns[] = str_starts_with($v, ':') && str_ends_with($v, ':') ? 'center' : (str_ends_with($v, ':') ? 'right' : 'left');
                $rows = []; $i += 2;
                while ($i < count($lines) && trim($lines[$i]) !== '' && strpos($lines[$i], '|') !== false) { $rows[] = $splitCells($lines[$i]); $i++; }
                $table = '<div class="geode-md-table-wrap"><table class="geode-md-table"><thead><tr>';
                foreach ($heads as $c => $v) $table .= '<th style="text-align:' . ($aligns[$c] ?? 'left') . '">' . render_markdown_safe($v, false) . '</th>';
                $table .= '</tr></thead><tbody>';
                foreach ($rows as $row) { $table .= '<tr>'; foreach ($heads as $c => $_) $table .= '<td style="text-align:' . ($aligns[$c] ?? 'left') . '">' . render_markdown_safe($row[$c] ?? '', false) . '</td>'; $table .= '</tr>'; }
                $table .= '</tbody></table></div>';
                $key = 'GEODEMDTABLE' . count($tables) . 'TOKEN'; $tables[$key] = $table; $out[] = $key; continue;
            }
            $out[] = $line; $i++;
        }
        $source = implode("\n", $out);
    }

    $underlines = []; $spriteFrames = []; $colorTags = [];
    $source = geode_markdown_transform_source($source, static function ($line) use (&$underlines, &$spriteFrames, &$colorTags) {
        $line = preg_replace_callback('/(?<!\\+)\+\+([^\n]+?)\+\+(?!\\+)/u', static function ($m) use (&$underlines) {
            $key = 'GEODEMDUNDERLINE' . count($underlines) . 'TOKEN'; $underlines[$key] = $m[1]; return $key;
        }, $line);
        $line = preg_replace_callback('/!\[([^\]]*)\]\(frame:([^\s)]+)(?:\s+["\'][^)]*["\'])?\)/i', static function ($m) use (&$spriteFrames) {
            $key = 'GEODEMDFRAME' . count($spriteFrames) . 'TOKEN'; $spriteFrames[$key] = ['alt' => $m[1], 'name' => $m[2]]; return $key;
        }, $line);
        $line = preg_replace_callback('/<(\/c|c(?:-[^<>]*|[ \t]+[^<>]*|[a-z]))>/i', static function ($m) use (&$colorTags) {
            $tag = strtolower($m[1]);
            if ($tag !== '/c' && geode_markdown_color_hex($tag) === null) return $m[0];
            $key = 'GEODEMDCOLORTAG' . count($colorTags) . 'TOKEN';
            $colorTags[$key] = '&lt;' . $tag . '&gt;';
            return $key;
        }, $line);
        return $line;
    });

    $parser = new class extends Parsedown {
        public function __construct() {
            $this->InlineTypes['w'] = ['Url'];
            $this->InlineTypes['@'] = ['EmailAddress'];
            $this->inlineMarkerList .= 'w@';
        }
        private function safeUrl($url, $allowSpecial = false) {
            $url = html_entity_decode(trim((string)$url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($url === '' || strlen($url) > 4096 || preg_match('/[\x00-\x20\x7f<>"\'`\\\\]/', $url)) return false;
            if ($allowSpecial && preg_match('/^(?:user|level|mod):[A-Za-z0-9_.-]{1,160}$/i', $url)) return true;
            $parts = parse_url($url);
            if (!is_array($parts) || empty($parts['scheme'])) return false;
            $scheme = strtolower($parts['scheme']);
            if (in_array($scheme, ['http', 'https', 'ftp'], true)) return !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) && filter_var($url, FILTER_VALIDATE_URL) !== false;
            if ($scheme === 'mailto') return filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL) !== false;
            return false;
        }
        private function decorateLink($inline) {
            if (!is_array($inline)) return $inline;
            $href = html_entity_decode((string)($inline['element']['attributes']['href'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!$this->safeUrl($href, true)) return null;
            $attrs = &$inline['element']['attributes'];
            if (preg_match('/^mod:(.+)$/i', $href, $m)) $href = '/ui/mod/' . rawurlencode($m[1]);
            elseif (preg_match('/^user:(\d+)$/i', $href, $m)) $href = 'https://gdbrowser.com/u/' . rawurlencode($m[1]);
            elseif (preg_match('/^level:(\d+)$/i', $href, $m)) $href = 'https://gdbrowser.com/' . rawurlencode($m[1]);
            $attrs['href'] = $href;
            if (isset($attrs['title'])) $attrs['title'] = (string)$attrs['title'];
            $attrs['rel'] = 'nofollow noopener noreferrer';
            if (!str_starts_with($href, '/') && stripos($href, 'mailto:') !== 0) $attrs['target'] = '_blank';
            return $inline;
        }
        protected function inlineLink($Excerpt) { return $this->decorateLink(parent::inlineLink($Excerpt)); }
        protected function inlineEmailTag($Excerpt) { return $this->decorateLink(parent::inlineEmailTag($Excerpt)); }
        protected function inlineEmailAddress($Excerpt) {
            $context = (string)($Excerpt['context'] ?? '');
            $offset = strlen($context) - strlen((string)($Excerpt['text'] ?? ''));
            if (!preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $context, $m, PREG_OFFSET_CAPTURE)) return null;
            $email = rtrim($m[0][0], '.,!?;:'); $position = $m[0][1];
            if ($offset < $position || $offset >= $position + strlen($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
            return $this->decorateLink(['position'=>$position,'extent'=>strlen($email),'element'=>['name'=>'a','text'=>$email,'attributes'=>['href'=>'mailto:'.$email]]]);
        }
        protected function inlineUrl($Excerpt) {
            $text = (string)($Excerpt['text'] ?? '');
            if (preg_match('/^www\.[A-Z0-9.-]+\.[A-Z]{2,}(?:\/[^\s<>]*)?/i', $text, $m)) {
                $url = rtrim($m[0], '.,!?;:)');
                return $this->decorateLink(['extent'=>strlen($url),'element'=>['name'=>'a','text'=>$url,'attributes'=>['href'=>'https://'.$url]]]);
            }
            // Parsedown calls inlineUrl at the colon in a URL, so keep its native
            // http(s) parser and add FTP through the complete line context.
            if (preg_match('/(?:^|\b)(ftp:\/\/[^\s<>]+)/i', (string)($Excerpt['context'] ?? ''), $m, PREG_OFFSET_CAPTURE)) {
                $url = rtrim($m[1][0], '.,!?;:)');
                $offset = strlen((string)$Excerpt['context']) - strlen($text);
                if ($offset >= $m[1][1] && $offset < $m[1][1] + strlen($url)) return $this->decorateLink(['position'=>$m[1][1],'extent'=>strlen($url),'element'=>['name'=>'a','text'=>$url,'attributes'=>['href'=>$url]]]);
            }
            return $this->decorateLink(parent::inlineUrl($Excerpt));
        }
        protected function inlineImage($Excerpt) {
            $inline = parent::inlineImage($Excerpt);
            if (!is_array($inline)) return null;
            $attrs = $inline['element']['attributes'] ?? [];
            $src = html_entity_decode((string)($attrs['src'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (str_starts_with($src, 'frame:')) {
                $frameSpec = substr($src, 6); $frameParts = explode('?', $frameSpec, 2); $name = htmlspecialchars($frameParts[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $alt = htmlspecialchars((string)($attrs['alt'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                return ['extent'=>$inline['extent'],'element'=>['name'=>'span','attributes'=>['class'=>'geode-md-frame-placeholder','title'=>'Geode sprite frame: '.$name],'text'=>$alt !== '' ? $alt : '[sprite: '.$name.']']];
            }
            if (!$this->safeUrl($src, false) || !preg_match('/^https?:/i', $src)) return null;
            $parts = parse_url($src); if (!is_array($parts)) return null;
            $scale = null; $width = null; $height = null; $keepQuery = [];
            foreach (explode('&', (string)($parts['query'] ?? '')) as $param) {
                if ($param === '') continue;
                $pair = explode('=', $param, 2); $key = rawurldecode($pair[0]); $value = rawurldecode($pair[1] ?? '');
                if (in_array($key, ['scale','width','height'], true) && is_numeric($value)) {
                    $n = (float)$value;
                    if ($n > 0 && $n <= 4096) { if ($key === 'scale') $scale = max(.1, min(4, $n)); elseif ($key === 'width') $width = $n; else $height = $n; }
                } else $keepQuery[] = $param;
            }
            $cleanSrc = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? '');
            if ($keepQuery) $cleanSrc .= '?' . implode('&', $keepQuery);
            if (isset($parts['fragment'])) $cleanSrc .= '#' . $parts['fragment'];
            if (!$this->safeUrl($cleanSrc, false)) return null;
            $style = 'display:inline-block;max-width:100%;height:auto;vertical-align:middle;';
            if ($width !== null) $style .= 'max-width:min(100%,' . ($width * ($scale ?? 1)) . 'px);';
            if ($height !== null) $style .= 'max-height:' . ($height * ($scale ?? 1)) . 'px;';
            if ($scale !== null && $width === null && $height === null) $style .= 'zoom:' . $scale . ';';
            $alt = htmlspecialchars((string)($attrs['alt'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return ['extent'=>$inline['extent'],'element'=>['name'=>'img','attributes'=>['src'=>$cleanSrc,'alt'=>$alt,'loading'=>'lazy','decoding'=>'async','referrerpolicy'=>'no-referrer','style'=>$style,'class'=>'geode-md-image']]];
        }
    };
    // Raw HTML is enabled only because the final output passes through a strict allowlist sanitizer.
    $parser->setMarkupEscaped(false);
    // Geode renders a normal newline as a soft space; only explicit Markdown hard breaks become <br>.
    $parser->setBreaksEnabled(false);
    $html = $parser->text($source);

    foreach ($underlines as $key => $value) $html = str_replace($key, '<u>' . $parser->line($value) . '</u>', $html);
    foreach ($colorTags as $key => $value) $html = str_replace($key, $value, $html);
    foreach ($spriteFrames as $key => $frame) {
        $label = trim($frame['alt']) !== '' ? $frame['alt'] : '[sprite: ' . $frame['name'] . ']';
        $replacement = '<span class="geode-md-frame-placeholder" title="Geode sprite frame: ' . htmlspecialchars($frame['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        $html = str_replace($key, $replacement, $html);
    }
    foreach ($tables as $key => $value) {
        $html = preg_replace('#<p>\s*' . preg_quote($key, '#') . '\s*</p>#', $value, $html);
        $html = str_replace($key, $value, $html);
    }
    $html = preg_replace('/<table(?![^>]*\bclass=)(?=[\s>])/', '<table class="geode-md-table"', $html);
    $html = preg_replace_callback('/<li>\s*\[([ xX])\]\s*/', static function ($m) {
        $checked = strtolower($m[1]) === 'x' ? ' checked' : '';
        return '<li class="geode-md-task"><input type="checkbox" disabled' . $checked . ' aria-label="Task"> ';
    }, $html);
    $html = geode_markdown_apply_colors($html);
    $html = geode_markdown_sanitize_html($html);
    return '<div class="geode-md-content">' . $html . '</div>';
}
