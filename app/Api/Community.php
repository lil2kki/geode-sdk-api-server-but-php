<?php

/**
 * Open Geode Index
 * Module: Api/Community
 *
 * Legacy global function signatures are kept stable for API compatibility.
 */

function notify_user($recipient, $type, $title, $body = '', $url = '/notifications', $actor = null) {
    $recipient = trim((string)$recipient);
    if ($recipient === '' || ($actor !== null && strcasecmp($recipient, (string)$actor) === 0)) return false;
    $rows = db_read('notifications.php');
    if (!is_array($rows)) $rows = [];
    $rows[] = [
        'id' => next_numeric_id($rows),
        'username' => $recipient,
        'actor' => $actor ? (string)$actor : null,
        'type' => text_width((string)$type, 32, ''),
        'title' => text_width((string)$title, 180, ''),
        'body' => text_width((string)$body, 300, ''),
        'url' => is_string($url) && strpos($url, '/') === 0 && strpos($url, '//') !== 0 ? $url : '/notifications',
        'created_at' => iso8601_utc(),
        'read_at' => null,
    ];
    if (count($rows) > 5000) $rows = array_slice($rows, -5000);
    return db_write('notifications.php', $rows);
}


function notification_url_matches_current_source($notification_url, $request_uri) {
    if (!is_string($notification_url) || $notification_url === '' || strpos($notification_url, '/') !== 0 || strpos($notification_url, '//') === 0) return false;
    $notification = parse_url($notification_url);
    $current = parse_url((string)$request_uri);
    if (!is_array($notification) || !is_array($current)) return false;
    $notification_path = rtrim((string)($notification['path'] ?? '/'), '/') ?: '/';
    $current_path = rtrim((string)($current['path'] ?? '/'), '/') ?: '/';
    if ($notification_path !== $current_path) return false;
    $notification_query = [];
    $current_query = [];
    parse_str((string)($notification['query'] ?? ''), $notification_query);
    parse_str((string)($current['query'] ?? ''), $current_query);
    foreach ($notification_query as $key => $value) {
        if (!array_key_exists($key, $current_query) || $current_query[$key] != $value) return false;
    }
    return true;
}


function mark_notifications_read_for_current_source($username) {
    $request_uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $current_path = (string)(parse_url($request_uri, PHP_URL_PATH) ?: '/');
    if ($current_path === '/notifications' || strpos($current_path, '/v1/') === 0) return;
    $rows = db_read('notifications.php');
    if (!is_array($rows) || !$rows) return;
    $now = iso8601_utc();
    $changed = false;
    foreach ($rows as $index => $row) {
        if (!is_array($row) || strcasecmp((string)($row['username'] ?? ''), (string)$username) !== 0 || !empty($row['read_at'])) continue;
        if (!notification_url_matches_current_source((string)($row['url'] ?? ''), $request_uri)) continue;
        $rows[$index]['read_at'] = $now;
        $changed = true;
    }
    if ($changed) db_write('notifications.php', $rows);
}


function notification_visual($row) {
    $actor = trim((string)($row['actor'] ?? ''));
    $avatar = $actor !== '' ? 'https://github.com/' . rawurlencode($actor) . '.png' : ICON_URL;
    $icon = $avatar;
    $kind = 'user';
    $url = (string)($row['url'] ?? '');
    if (preg_match('#^/ui/mod/([^/?#]+)#', $url, $match)) {
        $mod_id = rawurldecode($match[1]);
        $mods = db_read('mods.php');
        if (is_array($mods)) foreach ($mods as $mod) {
            if (!is_array($mod) || strcasecmp((string)($mod['id'] ?? ''), $mod_id) !== 0) continue;
            if (!empty($mod['logo_url']) && is_string($mod['logo_url'])) { $icon = $mod['logo_url']; $kind = 'mod'; }
            break;
        }
    }
    return ['actor_avatar_url' => $avatar, 'icon_url' => $icon, 'icon_kind' => $kind];
}


function api_notifications_index() {
    if (!require_auth()) return;
    header('Cache-Control: private, no-store');
    $username = current_user();
    $rows = db_read('notifications.php');
    if (!is_array($rows)) $rows = [];
    $mine = array_values(array_filter($rows, function ($row) use ($username) { return is_array($row) && strcasecmp((string)($row['username'] ?? ''), $username) === 0; }));
    usort($mine, function ($a, $b) { return (strtotime((string)($b['created_at'] ?? '')) ?: 0) <=> (strtotime((string)($a['created_at'] ?? '')) ?: 0); });
    $unread = 0;
    foreach ($mine as &$row) {
        if (empty($row['read_at'])) $unread++;
        $row = array_merge($row, notification_visual($row));
    }
    unset($row);
    json_response(['error' => '', 'payload' => ['data' => array_slice($mine, 0, 100), 'unread_count' => $unread]]);
}


function api_notifications_read() {
    if (!require_auth()) return;
    $body = json_input();
    if (!is_array($body)) $body = [];
    $username = current_user();
    $rows = db_read('notifications.php');
    if (!is_array($rows)) $rows = [];
    $id = isset($body['id']) ? (int)$body['id'] : 0;
    $now = iso8601_utc();
    $changed = 0;
    foreach ($rows as $i => $row) {
        if (!is_array($row) || strcasecmp((string)($row['username'] ?? ''), $username) !== 0 || !empty($row['read_at'])) continue;
        if ($id > 0 && (int)($row['id'] ?? 0) !== $id) continue;
        $rows[$i]['read_at'] = $now;
        $changed++;
    }
    if ($changed && !db_write('notifications.php', $rows)) return json_response(['error' => 'Could not update notifications', 'payload' => null], 500);
    json_response(['error' => '', 'payload' => ['updated' => $changed]]);
}


function message_developer_record($username) {
    $devs = db_read('developers.php');
    if (!is_array($devs)) return null;
    foreach ($devs as $developer) {
        if (is_array($developer) && strcasecmp((string)($developer['username'] ?? ''), (string)$username) === 0) return $developer;
    }
    return null;
}


function message_profile_data($username, $developer = null) {
    if (!is_array($developer)) $developer = message_developer_record($username);
    return [
        'username' => (string)$username,
        'display_name' => (string)($developer['display_name'] ?? $username),
        'avatar_url' => 'https://github.com/' . rawurlencode((string)$username) . '.png',
    ];
}


function api_messages_index() {
    if (!require_auth()) return;
    header('Cache-Control: private, no-store');
    $username = current_user();
    $messages = db_read('messages.php');
    if (!is_array($messages)) $messages = [];
    $threads = [];

    foreach ($messages as $message) {
        if (!is_array($message)) continue;
        $sender = (string)($message['sender'] ?? '');
        $recipient = (string)($message['recipient'] ?? '');
        if ($sender === '' || $recipient === '') continue;
        if (strcasecmp($sender, $username) === 0) $other = $recipient;
        elseif (strcasecmp($recipient, $username) === 0) $other = $sender;
        else continue;

        $key = strtolower($other);
        $created = strtotime((string)($message['created_at'] ?? '')) ?: 0;
        if (!isset($threads[$key])) {
            $threads[$key] = [
                'username' => $other,
                'last_message' => '',
                'last_message_at' => null,
                'last_message_timestamp' => 0,
                'last_message_by_me' => false,
                'unread_count' => 0,
            ];
        }
        if ($created >= $threads[$key]['last_message_timestamp']) {
            $threads[$key]['last_message'] = text_width((string)($message['body'] ?? ''), 180);
            $threads[$key]['last_message_at'] = $message['created_at'] ?? null;
            $threads[$key]['last_message_timestamp'] = $created;
            $threads[$key]['last_message_by_me'] = strcasecmp($sender, $username) === 0;
        }
        if (strcasecmp($recipient, $username) === 0 && empty($message['read_at'])) $threads[$key]['unread_count']++;
    }

    $unread = 0;
    foreach ($threads as &$thread) {
        $profile = message_profile_data($thread['username']);
        $thread['display_name'] = $profile['display_name'];
        $thread['avatar_url'] = $profile['avatar_url'];
        $thread['unread_count'] = (int)$thread['unread_count'];
        $unread += $thread['unread_count'];
        unset($thread['last_message_timestamp']);
    }
    unset($thread);
    $threads = array_values($threads);
    usort($threads, function ($a, $b) {
        return (strtotime((string)($b['last_message_at'] ?? '')) ?: 0) <=> (strtotime((string)($a['last_message_at'] ?? '')) ?: 0);
    });

    json_response(['error' => '', 'payload' => ['threads' => array_slice($threads, 0, 100), 'unread_count' => $unread]]);
}


function api_messages_thread($other_username) {
    if (!require_auth()) return;
    header('Cache-Control: private, no-store');
    if (!is_string($other_username) || !preg_match('/^[A-Za-z0-9-]{1,39}$/', $other_username)) return json_response(['error' => 'Invalid GitHub username', 'payload' => null], 400);
    $username = current_user();
    if (strcasecmp($username, $other_username) === 0) return json_response(['error' => 'You cannot open a conversation with yourself', 'payload' => null], 400);
    $partner = message_developer_record($other_username);
    if (!$partner) return json_response(['error' => 'User profile not found', 'payload' => null], 404);

    $messages = db_read('messages.php');
    if (!is_array($messages)) $messages = [];
    $matches = [];
    $conversationById = [];
    foreach ($messages as $index => $message) {
        if (!is_array($message)) continue;
        $from_me = strcasecmp((string)($message['sender'] ?? ''), $username) === 0 && strcasecmp((string)($message['recipient'] ?? ''), $other_username) === 0;
        $to_me = strcasecmp((string)($message['sender'] ?? ''), $other_username) === 0 && strcasecmp((string)($message['recipient'] ?? ''), $username) === 0;
        if ($from_me || $to_me) {
            $matches[] = ['index' => $index, 'message' => $message];
            $messageId = (int)($message['id'] ?? 0);
            if ($messageId > 0) $conversationById[$messageId] = $message;
        }
    }
    usort($matches, function ($a, $b) {
        return (strtotime((string)($a['message']['created_at'] ?? '')) ?: 0) <=> (strtotime((string)($b['message']['created_at'] ?? '')) ?: 0);
    });
    $has_more = count($matches) > 200;
    if ($has_more) $matches = array_slice($matches, -200);

    $now = iso8601_utc();
    $changed = false;
    $rows = [];
    foreach ($matches as $entry) {
        $index = $entry['index'];
        $message = $entry['message'];
        if (strcasecmp((string)($message['recipient'] ?? ''), $username) === 0 && empty($message['read_at'])) {
            $messages[$index]['read_at'] = $now;
            $message['read_at'] = $now;
            $changed = true;
        }
        $replyTo = null;
        $replyToId = (int)($message['reply_to_id'] ?? 0);
        if ($replyToId > 0 && isset($conversationById[$replyToId])) {
            $quotedMessage = $conversationById[$replyToId];
            $replyTo = [
                'id' => $replyToId,
                'sender' => (string)($quotedMessage['sender'] ?? ''),
                'body' => text_width((string)($quotedMessage['body'] ?? ''), 240),
            ];
        }
        $rows[] = [
            'id' => (int)($message['id'] ?? 0),
            'sender' => (string)($message['sender'] ?? ''),
            'recipient' => (string)($message['recipient'] ?? ''),
            'body' => (string)($message['body'] ?? ''),
            'body_html' => render_markdown_safe($message['body'] ?? ''),
            'created_at' => $message['created_at'] ?? null,
            'read_at' => $message['read_at'] ?? null,
            'reply_to' => $replyTo,
        ];
    }
    if ($changed && !db_write('messages.php', $messages)) return json_response(['error' => 'Could not update message read status', 'payload' => null], 500);

    // Opening a conversation also marks its message notifications as read.
    $notifications = db_read('notifications.php');
    if (is_array($notifications)) {
        $notificationsChanged = false;
        foreach ($notifications as $notificationIndex => $notification) {
            if (!is_array($notification) || strcasecmp((string)($notification['username'] ?? ''), $username) !== 0 || !empty($notification['read_at'])) continue;
            if (($notification['type'] ?? '') !== 'message' || strcasecmp((string)($notification['actor'] ?? ''), $other_username) !== 0) continue;
            $notifications[$notificationIndex]['read_at'] = $now;
            $notificationsChanged = true;
        }
        if ($notificationsChanged) db_write('notifications.php', $notifications);
    }

    json_response(['error' => '', 'payload' => [
        'partner' => message_profile_data($other_username, $partner),
        'messages' => $rows,
        'has_more' => $has_more,
    ]]);
}


function api_messages_send($recipient) {
    if (!require_auth()) return;
    header('Cache-Control: private, no-store');
    $username = current_user();
    rate_limit('message-send-' . substr(hash('sha256', strtolower((string)$username)), 0, 12), 20, 60);
    if (!is_string($recipient) || !preg_match('/^[A-Za-z0-9-]{1,39}$/', $recipient)) return json_response(['error' => 'Invalid GitHub username', 'payload' => null], 400);
    if (strcasecmp($username, $recipient) === 0) return json_response(['error' => 'You cannot message yourself', 'payload' => null], 400);
    $partner = message_developer_record($recipient);
    if (!$partner) return json_response(['error' => 'User profile not found', 'payload' => null], 404);

    $body = json_input();
    if (!is_array($body)) return json_response(['error' => request_input_error('bad request'), 'payload' => null], 400);
    if (!isset($body['body']) || (!is_string($body['body']) && !is_numeric($body['body']))) return json_response(['error' => 'Message body must be text', 'payload' => null], 400);
    $content = trim(clean_utf8((string)$body['body']));
    if ($content === '' || strlen($content) > 5000) return json_response(['error' => 'Message must contain 1–5000 bytes of text', 'payload' => null], 400);
    $replyToId = 0;
    if (array_key_exists('reply_to_id', $body) && $body['reply_to_id'] !== null && $body['reply_to_id'] !== '') {
        if (!is_scalar($body['reply_to_id']) || !ctype_digit((string)$body['reply_to_id']) || (int)$body['reply_to_id'] < 1) return json_response(['error' => 'Invalid reply target', 'payload' => null], 400);
        $replyToId = (int)$body['reply_to_id'];
    }

    if (!ensure_developer_record($username, $username)) return json_response(['error' => 'Could not initialize your user profile', 'payload' => null], 500);
    $messages = db_read('messages.php');
    if (!is_array($messages)) $messages = [];
    if ($replyToId > 0) {
        $replyTargetFound = false;
        foreach ($messages as $existingMessage) {
            if (!is_array($existingMessage) || (int)($existingMessage['id'] ?? 0) !== $replyToId) continue;
            $sameConversation =
                (strcasecmp((string)($existingMessage['sender'] ?? ''), $username) === 0 && strcasecmp((string)($existingMessage['recipient'] ?? ''), $recipient) === 0) ||
                (strcasecmp((string)($existingMessage['sender'] ?? ''), $recipient) === 0 && strcasecmp((string)($existingMessage['recipient'] ?? ''), $username) === 0);
            if ($sameConversation) $replyTargetFound = true;
            break;
        }
        if (!$replyTargetFound) return json_response(['error' => 'The message you are replying to was not found in this conversation', 'payload' => null], 400);
    }
    $message = [
        'id' => next_numeric_id($messages),
        'sender' => $username,
        'recipient' => $recipient,
        'body' => $content,
        'reply_to_id' => $replyToId > 0 ? $replyToId : null,
        'created_at' => iso8601_utc(),
        'read_at' => null,
    ];
    $messages[] = $message;
    if (!db_write('messages.php', $messages)) return json_response(['error' => 'Could not save message', 'payload' => null], 500);
    api_log('message.send', ['recipient' => $recipient, 'message_id' => $message['id']]);
    notify_user($recipient, 'message', 'New message from @' . $username, text_width($content, 180), '/messages?to=' . rawurlencode($username), $username);
    json_response(['error' => '', 'payload' => ['id' => $message['id'], 'created_at' => $message['created_at']]], 201);
}


function mod_vote_identity() {
    $username = current_user();
    if (is_string($username) && $username !== '') return 'user:' . hash('sha256', strtolower($username));
    return 'guest:' . hash('sha256', session_id());
}


function mod_vote_summary($modid) {
    $all = db_read('mod_votes.php');
    if (!is_array($all)) $all = [];
    $votes = is_array($all[$modid]['votes'] ?? null) ? $all[$modid]['votes'] : [];
    $likes = 0; $dislikes = 0;
    foreach ($votes as $entry) {
        $vote = is_array($entry) ? ($entry['vote'] ?? null) : $entry;
        if ($vote === 'like') $likes++;
        elseif ($vote === 'dislike') $dislikes++;
    }
    $identity = mod_vote_identity();
    $mine = $votes[$identity] ?? null;
    if (is_array($mine)) $mine = $mine['vote'] ?? null;
    return ['likes' => $likes, 'dislikes' => $dislikes, 'my_vote' => $mine];
}


function api_mod_vote($modid) {
    $headers = getallheaders_lower();
    $sent = $headers['x-csrf-token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || $sent === '' || !hash_equals(CSRF_TOKEN, $sent)) return json_response(['error' => 'CSRF token mismatch. Reload the page and try again.', 'payload' => null], 403);
    if (!mod_exists_local($modid)) return json_response(['error' => 'Mod not found', 'payload' => null], 404);
    rate_limit('mod-vote', 30, 60);
    $body = json_input();
    $vote = is_array($body) ? (string)($body['vote'] ?? '') : '';
    if (!in_array($vote, ['like', 'dislike'], true)) return json_response(['error' => 'Vote must be like or dislike', 'payload' => null], 400);
    $identity = mod_vote_identity();
    $result = null;
    $ok = db_update('mod_votes.php', function ($all) use ($modid, $identity, $vote, &$result) {
        if (!is_array($all)) $all = [];
        if (!isset($all[$modid]) || !is_array($all[$modid])) $all[$modid] = ['votes' => []];
        if (!isset($all[$modid]['votes']) || !is_array($all[$modid]['votes'])) $all[$modid]['votes'] = [];
        $current = $all[$modid]['votes'][$identity] ?? null;
        $currentVote = is_array($current) ? ($current['vote'] ?? null) : $current;
        if ($currentVote === $vote) unset($all[$modid]['votes'][$identity]);
        else $all[$modid]['votes'][$identity] = ['vote' => $vote, 'updated_at' => time()];
        $likes = 0; $dislikes = 0;
        foreach ($all[$modid]['votes'] as $voter => $entry) {
            $entryVote = is_array($entry) ? ($entry['vote'] ?? null) : $entry;
            $updatedAt = (int)(is_array($entry) ? ($entry['updated_at'] ?? 0) : 0);
            if (strpos((string)$voter, 'guest:') === 0 && $updatedAt > 0 && $updatedAt < time() - 180 * 86400) {
                unset($all[$modid]['votes'][$voter]);
                continue;
            }
            if ($entryVote === 'like') $likes++;
            elseif ($entryVote === 'dislike') $dislikes++;
        }
        $savedVote = $all[$modid]['votes'][$identity] ?? null;
        $result = ['likes' => $likes, 'dislikes' => $dislikes, 'my_vote' => is_array($savedVote) ? ($savedVote['vote'] ?? null) : $savedVote];
        return $all;
    }, []);
    if (!$ok || !is_array($result)) return json_response(['error' => 'Could not save your vote. Please try again.', 'payload' => null], 500);
    json_response(['error' => '', 'payload' => $result]);
}


function mod_exists_local($modid) {
    $mods = db_read('mods.php');
    if (!is_array($mods)) return false;
    foreach ($mods as $mod) if (is_array($mod) && ($mod['id'] ?? null) === $modid) return true;
    return false;
}


function comment_clean_body($value) {
    if (!is_string($value) && !is_numeric($value)) return null;
    $body = trim(clean_utf8((string)$value));
    if ($body === '' || strlen($body) > 12000) return null;
    return $body;
}


function comment_public_data($comment, $mod, $viewer = null) {
    static $devs = null;
    if ($devs === null) {
        $devs = db_read('developers.php');
        if (!is_array($devs)) $devs = [];
    }
    $username = (string)($comment['username'] ?? '');
    $developer = null;
    foreach ($devs as $d) if (is_array($d) && strcasecmp((string)($d['username'] ?? ''), $username) === 0) { $developer = $d; break; }
    $can_delete = ($viewer !== null && strcasecmp($viewer, $username) === 0) || ($viewer !== null && is_admin()) || ($viewer !== null && mod_user_can_manage($mod, $viewer));
    $liked_by = is_array($comment['liked_by'] ?? null) ? $comment['liked_by'] : [];
    return [
        'id' => (int)($comment['id'] ?? 0),
        'parent_id' => isset($comment['parent_id']) ? (int)$comment['parent_id'] : null,
        'username' => $username,
        'display_name' => (string)($developer['display_name'] ?? $username),
        'verified' => !empty($developer['verified']),
        'avatar_url' => 'https://github.com/' . rawurlencode($username) . '.png',
        'body' => (string)($comment['body'] ?? ''),
        'body_html' => render_markdown_safe($comment['body'] ?? ''),
        'created_at' => $comment['created_at'] ?? null,
        'updated_at' => $comment['updated_at'] ?? null,
        'likes' => count($liked_by),
        'liked_by_me' => $viewer !== null && in_array($viewer, $liked_by, true),
        'can_edit' => $viewer !== null && strcasecmp($viewer, $username) === 0,
        'can_delete' => $can_delete,
    ];
}


function api_mod_comments_index($modid) {
    if (!mod_exists_local($modid)) return json_response(['error' => 'Mod not found', 'payload' => null], 404);
    $all = db_read('comments.php');
    if (!is_array($all)) $all = [];
    $rows = [];
    foreach ($all as $comment) if (is_array($comment) && ($comment['mod_id'] ?? null) === $modid) $rows[] = $comment;
    usort($rows, function ($a, $b) { return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0); });
    $count = count($rows);
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $per_page = isset($_GET['per_page']) ? max(1, min(100, (int)$_GET['per_page'])) : 100;
    $rows = array_slice($rows, ($page - 1) * $per_page, $per_page);
    $mods = db_read('mods.php');
    $mod = [];
    foreach ((array)$mods as $candidate) if (is_array($candidate) && ($candidate['id'] ?? null) === $modid) { $mod = $candidate; break; }
    $viewer = current_user();
    $public = [];
    foreach ($rows as $comment) $public[] = comment_public_data($comment, $mod, $viewer);
    json_response(['error' => '', 'payload' => ['data' => $public, 'count' => $count, 'page' => $page, 'per_page' => $per_page]]);
}


function api_mod_comments_create($modid) {
    if (!require_auth()) return;
    rate_limit('comment-create', 12, 60);
    if (!mod_exists_local($modid)) return json_response(['error' => 'Mod not found', 'payload' => null], 404);
    $body = json_input();
    if (!is_array($body)) return json_response(['error' => request_input_error('bad request'), 'payload' => null], 400);
    $content = comment_clean_body($body['body'] ?? ($body['comment'] ?? null));
    if ($content === null) return json_response(['error' => 'Comment must contain 1–12000 bytes of text', 'payload' => null], 400);
    $parent_id = isset($body['parent_id']) && $body['parent_id'] !== '' ? (int)$body['parent_id'] : null;
    $comments = db_read('comments.php');
    if (!is_array($comments)) $comments = [];
    if ($parent_id !== null) {
        $parent = null;
        foreach ($comments as $entry) if (is_array($entry) && (int)($entry['id'] ?? 0) === $parent_id && ($entry['mod_id'] ?? null) === $modid) { $parent = $entry; break; }
        if (!$parent || !empty($parent['parent_id'])) return json_response(['error' => 'Replies must target an existing top-level comment', 'payload' => null], 400);
    }
    $username = current_user();
    ensure_developer_record($username, $username);
    $comment = ['id' => next_numeric_id($comments), 'mod_id' => $modid, 'parent_id' => $parent_id, 'username' => $username, 'body' => $content, 'liked_by' => [], 'created_at' => iso8601_utc(), 'updated_at' => null];
    $comments[] = $comment;
    if (!db_write('comments.php', $comments)) return json_response(['error' => 'Could not save comment', 'payload' => null], 500);
    api_log('comment.create', ['mod_id' => $modid, 'comment_id' => $comment['id']]);
    $mods_for_notice = db_read('mods.php');
    $target_mod = [];
    foreach ((array)$mods_for_notice as $candidate) if (is_array($candidate) && ($candidate['id'] ?? null) === $modid) { $target_mod = $candidate; break; }
    if ($parent_id !== null) {
        foreach ($comments as $existing_comment) if (is_array($existing_comment) && (int)($existing_comment['id'] ?? 0) === $parent_id) { notify_user((string)($existing_comment['username'] ?? ''), 'reply', '@' . $username . ' replied to your comment', text_width($content, 180), '/ui/mod/' . rawurlencode($modid) . '#community-comments', $username); break; }
    } else {
        foreach ((array)($target_mod['developers'] ?? []) as $developer) if (is_array($developer) && !empty($developer['username'])) notify_user((string)$developer['username'], 'comment', 'New comment on ' . (string)($target_mod['versions'][0]['name'] ?? $modid), text_width($content, 180), '/ui/mod/' . rawurlencode($modid) . '#community-comments', $username);
    }
    $mods = db_read('mods.php');
    $mod = [];
    foreach ((array)$mods as $candidate) if (is_array($candidate) && ($candidate['id'] ?? null) === $modid) { $mod = $candidate; break; }
    json_response(['error' => '', 'payload' => comment_public_data($comment, $mod, $username)], 201);
}


function api_mod_comment_update($modid, $comment_id) {
    if (!require_auth()) return;
    $comments = db_read('comments.php');
    if (!is_array($comments)) $comments = [];
    $body = json_input();
    if (!is_array($body)) return json_response(['error' => request_input_error('bad request'), 'payload' => null], 400);
    $content = comment_clean_body($body['body'] ?? null);
    if ($content === null) return json_response(['error' => 'Comment must contain 1–12000 bytes of text', 'payload' => null], 400);
    $username = current_user();
    foreach ($comments as $i => $comment) {
        if (!is_array($comment) || (int)($comment['id'] ?? 0) !== $comment_id || ($comment['mod_id'] ?? null) !== $modid) continue;
        if (strcasecmp((string)($comment['username'] ?? ''), $username) !== 0 && !is_admin()) return json_response(['error' => 'You can only edit your own comments', 'payload' => null], 403);
        $comments[$i]['body'] = $content;
        $comments[$i]['updated_at'] = iso8601_utc();
        if (!db_write('comments.php', $comments)) return json_response(['error' => 'Could not save comment', 'payload' => null], 500);
        $mods = db_read('mods.php'); $mod = [];
        foreach ((array)$mods as $candidate) if (is_array($candidate) && ($candidate['id'] ?? null) === $modid) { $mod = $candidate; break; }
        return json_response(['error' => '', 'payload' => comment_public_data($comments[$i], $mod, $username)]);
    }
    json_response(['error' => 'Comment not found', 'payload' => null], 404);
}


function api_mod_comment_delete($modid, $comment_id) {
    if (!require_auth()) return;
    $comments = db_read('comments.php');
    if (!is_array($comments)) $comments = [];
    $mods = db_read('mods.php');
    $mod = [];
    foreach ((array)$mods as $candidate) if (is_array($candidate) && ($candidate['id'] ?? null) === $modid) { $mod = $candidate; break; }
    $username = current_user();
    $target = null;
    foreach ($comments as $comment) if (is_array($comment) && (int)($comment['id'] ?? 0) === $comment_id && ($comment['mod_id'] ?? null) === $modid) { $target = $comment; break; }
    if (!$target) return json_response(['error' => 'Comment not found', 'payload' => null], 404);
    $allowed = strcasecmp((string)($target['username'] ?? ''), $username) === 0 || is_admin() || mod_user_can_manage($mod, $username);
    if (!$allowed) return json_response(['error' => 'You cannot delete this comment', 'payload' => null], 403);
    $remove_ids = [$comment_id];
    if (empty($target['parent_id'])) foreach ($comments as $comment) if (is_array($comment) && (int)($comment['parent_id'] ?? 0) === $comment_id) $remove_ids[] = (int)$comment['id'];
    $comments = array_values(array_filter($comments, function ($comment) use ($remove_ids, $modid) {
        return !is_array($comment) || ($comment['mod_id'] ?? null) !== $modid || !in_array((int)($comment['id'] ?? 0), $remove_ids, true);
    }));
    if (!db_write('comments.php', $comments)) return json_response(['error' => 'Could not save comment changes', 'payload' => null], 500);
    api_log('comment.delete', ['mod_id' => $modid, 'comment_id' => $comment_id]);
    json_response(['error' => '', 'payload' => ['deleted' => true]]);
}


function api_mod_comment_reaction($modid, $comment_id) {
    if (!require_auth()) return;
    rate_limit('comment-reaction', 60, 60);
    $comments = db_read('comments.php');
    if (!is_array($comments)) $comments = [];
    $username = current_user();
    foreach ($comments as $i => $comment) {
        if (!is_array($comment) || (int)($comment['id'] ?? 0) !== $comment_id || ($comment['mod_id'] ?? null) !== $modid) continue;
        $liked = is_array($comment['liked_by'] ?? null) ? $comment['liked_by'] : [];
        $was_liked = in_array($username, $liked, true);
        if ($was_liked) $liked = array_values(array_filter($liked, function ($u) use ($username) { return $u !== $username; }));
        else $liked[] = $username;
        $comments[$i]['liked_by'] = array_values(array_unique($liked));
        if (!db_write('comments.php', $comments)) return json_response(['error' => 'Could not save reaction', 'payload' => null], 500);
        if (!$was_liked) notify_user((string)($comment['username'] ?? ''), 'reaction', '@' . $username . ' liked your comment', '', '/ui/mod/' . rawurlencode($modid) . '#community-comments', $username);
        return json_response(['error' => '', 'payload' => ['likes' => count($comments[$i]['liked_by']), 'liked_by_me' => in_array($username, $comments[$i]['liked_by'], true)]]);
    }
    json_response(['error' => 'Comment not found', 'payload' => null], 404);
}


function api_deprecations_index($modid) {
    $deprec = db_read('deprecations.php');
    if (!is_array($deprec)) $deprec = [];
    $out = array_values(array_filter($deprec, fn($d) => is_array($d) && isset($d['mod_id']) && $d['mod_id'] === $modid));
    json_response(['error' => '', 'payload' => $out]);
}


function api_deprecations_create($modid) {
    if (!require_auth()) return;
    if (!valid_mod_id($modid)) return json_response(['error' => 'Invalid mod ID', 'payload' => null], 400);
    $mods = db_read('mods.php');
    $targetMod = null;
    foreach ((array)$mods as $candidate) if (is_array($candidate) && ($candidate['id'] ?? null) === $modid) { $targetMod = $candidate; break; }
    if ($targetMod === null) return json_response(['error' => 'Mod not found', 'payload' => null], 404);
    if (!mod_user_can_manage($targetMod)) return json_response(['error' => 'Only the mod owner or an administrator can add a deprecation', 'payload' => null], 403);
    $body = json_input();
    if (!is_array($body) || !isset($body['reason']) || !is_scalar($body['reason'])) return json_response(['error' => request_input_error('reason is required'), 'payload' => null], 400);

    $reason = trim((string)$body['reason']);
    if ($reason === '' || strlen($reason) > 10000) return json_response(['error' => 'reason must be between 1 and 10000 bytes', 'payload' => null], 400);
    $row = null;
    $ok = db_update('deprecations.php', function ($deprecations) use ($modid, $reason, &$row) {
        if (!is_array($deprecations)) $deprecations = [];
        $row = [
            'id' => next_numeric_id($deprecations),
            'mod_id' => $modid,
            'by' => current_user(),
            'reason' => clean_utf8($reason),
            'created_at' => iso8601_utc(),
        ];
        $deprecations[] = $row;
        return $deprecations;
    }, []);
    if (!$ok || !is_array($row)) return json_response(['error' => 'Could not save deprecation', 'payload' => null], 500);
    json_response(['error' => '', 'payload' => $row], 201);
}


function api_deprecations_clear_all($modid) {
    if (!require_admin()) return;
    $deprec = db_read('deprecations.php');
    if (!is_array($deprec)) $deprec = [];
    $deprec = array_values(array_filter($deprec, fn($d) => !is_array($d) || !isset($d['mod_id']) || $d['mod_id'] !== $modid));
    if (!db_write('deprecations.php', $deprec)) return json_response(['error' => 'Could not clear deprecations', 'payload' => null], 500);
    json_response(['error' => '', 'payload' => null], 204);
}


function api_deprecations_update($modid, $depid) {
    if (!require_admin()) return;
    $body = json_input();
    if (!is_array($body) || !$body) return json_response(['error' => request_input_error('bad request'), 'payload' => null], 400);

    $deprec = db_read('deprecations.php') ?: [];
    foreach ($deprec as $i => $d) {
        if (is_array($d) && (int)($d['id'] ?? 0) === $depid && ($d['mod_id'] ?? null) === $modid) {
            if (isset($body['by'])) {
                if (!is_scalar($body['by'])) return json_response(['error' => 'by must be text', 'payload' => null], 400);
                $deprec[$i]['by'] = clean_utf8((string)$body['by']);
            }
            if (isset($body['reason'])) {
                if (!is_scalar($body['reason']) || trim((string)$body['reason']) === '' || strlen((string)$body['reason']) > 10000) return json_response(['error' => 'reason must be text between 1 and 10000 bytes', 'payload' => null], 400);
                $deprec[$i]['reason'] = clean_utf8((string)$body['reason']);
            }
            if (!db_write('deprecations.php', $deprec)) return json_response(['error' => 'Could not save deprecation', 'payload' => null], 500);
            return json_response(['error' => '', 'payload' => $deprec[$i]], 200);
        }
    }
    json_response(['error' => 'not found', 'payload' => null], 404);
}


function api_deprecations_delete($modid, $depid) {
    if (!require_admin()) return;
    $deprec = db_read('deprecations.php');
    if (!is_array($deprec)) $deprec = [];
    foreach ($deprec as $i => $d) {
        if (is_array($d) && (int)($d['id'] ?? 0) === $depid && ($d['mod_id'] ?? null) === $modid) {
            array_splice($deprec, $i, 1);
            if (!db_write('deprecations.php', $deprec)) return json_response(['error' => 'Could not delete deprecation', 'payload' => null], 500);
            return json_response(['error' => '', 'payload' => null], 204);
        }
    }
    json_response(['error' => 'not found', 'payload' => null], 404);
}
