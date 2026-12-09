<?php
/** Chat history, approvals, alerts and memory controls for the copilot UI. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
header('Content-Type: application/json; charset=utf-8');
$user = current_user();
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$in = $post ? $_POST : $_GET;
$do = input($in, 'do');
if ($post) verify_csrf_value($_POST['_token'] ?? null);
elseif (!in_array($do, ['list', 'get', 'status'], true)) { http_response_code(405); echo json_encode(['error' => 'Use POST.']); exit; }

try {
    $id = input_int($in, 'id');
    $own = function () use ($user, $id) { return ai_conversation($user, $id) ?? throw new RuntimeException('Conversation not found.'); };
    $out = match ($do) {
        'list' => ['conversations' => mfg_fetch('SELECT id, title, pinned, updated_at, DATEDIFF(CURDATE(), DATE(updated_at)) AS age FROM ai_conversations WHERE user_id = :u AND title LIKE :q ORDER BY pinned DESC, updated_at DESC, id DESC LIMIT 100',
            [':u' => $user['id'], ':q' => ai_like(input($in, 'q'))])],
        'get' => ['conversation' => $own(), 'messages' => ai_messages($user, $id)],
        'status' => (function () use ($user) { ai_memory_warm($user); return ['live' => ai_live(), 'memory' => ai_memory_status()]; })(),
        'rename' => (function () use ($own, $id) {
            $own(); $t = mb_substr(input($_POST, 'title'), 0, 120);
            if ($t === '') throw new RuntimeException('Enter a name.');
            db()->prepare('UPDATE ai_conversations SET title = ?, updated_at = updated_at WHERE id = ?')->execute([$t, $id]);
            return ['ok' => true];
        })(),
        'pin' => (function () use ($own, $id) { $own(); db()->prepare('UPDATE ai_conversations SET pinned = 1 - pinned, updated_at = updated_at WHERE id = ?')->execute([$id]); return ['ok' => true]; })(),
        'delete' => (function () use ($own, $id) { $own(); db()->prepare('DELETE FROM ai_conversations WHERE id = ?')->execute([$id]); return ['ok' => true]; })(),
        'approve', 'reject' => ['action' => ai_action_decide($user, $id, $do === 'approve')],
        'transcribe' => (function () {
            if (!ai_live()) throw new RuntimeException('This browser needs a Gemini API key for voice input. Chrome and Edge work without one.');
            $f = $_FILES['audio'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 4 * 1024 * 1024) throw new RuntimeException('The recording could not be read. Keep it under a minute.');
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
            $mime = ['video/webm' => 'audio/webm', 'audio/webm' => 'audio/webm', 'application/ogg' => 'audio/ogg', 'audio/ogg' => 'audio/ogg', 'video/mp4' => 'audio/mp4', 'audio/mp4' => 'audio/mp4', 'audio/x-m4a' => 'audio/mp4', 'audio/x-wav' => 'audio/wav', 'audio/wav' => 'audio/wav'][$mime]
                ?? throw new RuntimeException('That recording format is not supported.');
            session_write_close();
            return ['text' => ai_transcribe(file_get_contents($f['tmp_name']), $mime, input($_POST, 'lang'))];
        })(),
        'forget' => ['ok' => true, 'complete' => ai_memory_forget($user)],
        default => throw new RuntimeException('Unknown request.'),
    };
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (RuntimeException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()]);
}
