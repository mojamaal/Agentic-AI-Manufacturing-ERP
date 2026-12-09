<?php
/**
 * Long-term copilot memory, backed by TencentDB Agent Memory (memory-gateway/start.mjs).
 *
 * Isolation: the open-source gateway has one memory store per process, so the router runs one
 * process and data folder per user *and role*. A user whose role changes starts a fresh store
 * and cannot recall figures that only their old role was allowed to see.
 *
 * Memory is a convenience: every call fails silently and quickly when the gateway is down.
 */

function ai_memory_scope(array $user): string
{
    return 'u' . (int) $user['id'] . '-' . preg_replace('/[^a-z_]/', '', (string) $user['role']);
}

function ai_memory_call(string $method, string $path, ?array $body = null, int $timeoutMs = 4000): ?array
{
    $m = ai_config()['memory'];
    if (empty($m['enabled']) || empty($m['token'])) return null;
    $ch = curl_init(rtrim($m['url'], '/') . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 600, CURLOPT_TIMEOUT_MS => $timeoutMs, CURLOPT_PROXY => '',
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $m['token'], 'Content-Type: application/json'],
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($raw === false || $code !== 200) return null;
    $json = json_decode((string) $raw, true);
    return is_array($json) ? $json : null;
}

/** 'off' | 'down' | 'up' */
function ai_memory_status(): string
{
    if (empty(ai_config()['memory']['enabled'])) return 'off';
    return ai_memory_call('GET', '/health', null, 800) ? 'up' : 'down';
}

/** Start the user's memory process early so the first question does not wait for it. */
function ai_memory_warm(array $user): void
{
    ai_memory_call('POST', '/u/' . ai_memory_scope($user) . '/warm', [], 700);
}

/** Memories relevant to $query from this user's earlier conversations, as plain text ('' if none). */
function ai_memory_recall(array $user, int $conversationId, string $query): string
{
    $base = '/u/' . ai_memory_scope($user);
    $parts = [];
    $recall = ai_memory_call('POST', $base . '/recall', ['query' => $query, 'session_key' => 'conv-' . $conversationId], 3000);
    if (!empty($recall['context'])) $parts[] = trim($recall['context']);

    $hits = ai_memory_call('POST', $base . '/search/conversations', ['query' => $query, 'limit' => 6], 3000);
    if (!empty($hits['total'])) {
        // Drop hits from the current chat: that history is already in the prompt.
        $blocks = array_filter(
            preg_split('/^---$/m', (string) $hits['results']),
            fn($b) => str_contains($b, 'Session: ') && !preg_match('/Session: conv-' . $conversationId . '\b/', $b)
        );
        if ($blocks) $parts[] = "Earlier conversations:\n" . implode("\n---\n", array_map('trim', $blocks));
    }
    if (!$parts) {
        $builtin = ai_memory_builtin($user, $conversationId, $query);
        if ($builtin !== '') $parts[] = $builtin;
    }
    return mb_substr(implode("\n\n", $parts), 0, 6000);
}

/** Fallback when the gateway is off or still starting: keyword search over this user's own past chats. */
function ai_memory_builtin(array $user, int $conversationId, string $query): string
{
    $words = array_slice(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query)), fn($w) => mb_strlen($w) > 3)), 0, 6);
    if (!$words) return '';
    $score = implode(' + ', array_fill(0, count($words), '(m.content LIKE ?)'));
    // Same role only, so a role change never brings back figures the new role may not see.
    $st = db()->prepare("SELECT m.content, ($score) AS score FROM ai_messages m JOIN ai_conversations c ON c.id = m.conversation_id
        WHERE c.user_id = ? AND c.role = ? AND c.id <> ? AND m.role = 'user' AND m.created_at > ? HAVING score > 0 ORDER BY score DESC, m.content LIMIT 4");
    $st->execute(array_merge(array_map(fn($w) => '%' . addcslashes($w, '%_\\') . '%', $words),
        [$user['id'], $user['role'], $conversationId, setting('ai_forget_' . (int) $user['id'], '1970-01-01 00:00:00')]));
    return implode("\n", array_map(fn($r) => '- The user earlier said: ' . mb_substr(preg_replace('/\s+/', ' ', $r['content']), 0, 400), $st->fetchAll()));
}

function ai_memory_capture(array $user, int $conversationId, string $question, string $answer): void
{
    if (trim($answer) === '') return;
    ai_memory_call('POST', '/u/' . ai_memory_scope($user) . '/capture', [
        'user_content' => mb_substr($question, 0, 8000), 'assistant_content' => mb_substr($answer, 0, 8000),
        'session_key' => 'conv-' . $conversationId,
    ], 60000);
}

/** Erase everything the copilot remembers about this user. */
function ai_memory_forget(array $user): bool
{
    db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE setting_value = NOW()')->execute(['ai_forget_' . (int) $user['id']]);
    $status = ai_memory_status();
    if ($status !== 'up') return $status === 'off';
    return ai_memory_call('DELETE', '/u/' . (int) $user['id'], null, 15000) !== null;
}
