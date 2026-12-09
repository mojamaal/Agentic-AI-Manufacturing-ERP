<?php
/** One copilot question, answered as a server-sent event stream. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_login();
require_post();
verify_csrf_value($_POST['_token'] ?? null);

$fail = function (string $m, int $code = 422): never { http_response_code($code); header('Content-Type: application/json'); echo json_encode(['error' => $m]); exit; };

$text = mb_substr(input($_POST, 'message'), 0, 6000);
$file = null;
if (!empty($_FILES['file']['name'])) {
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) $fail('Attach a file up to 5 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
    if (!in_array($mime, ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
        if (!str_starts_with($mime, 'text/')) $fail('Attach a PDF, an image, or a text or CSV file.');
        $mime = 'text/plain';
    }
    // Read into the request only; the file is not stored on the server.
    $file = ['name' => mb_substr(basename($f['name']), 0, 120), 'mime' => $mime, 'data' => file_get_contents($f['tmp_name'])];
    if ($text === '') $text = 'Read this document and tell me what you found. Flag anything you are unsure of.';
}
if ($text === '') $fail('Type a question first.');

$user = current_user();
$mode = array_key_exists(input($_POST, 'mode'), ai_modes()) ? input($_POST, 'mode') : 'ask';
$agent = array_key_exists(input($_POST, 'agent'), ai_agents()) ? input($_POST, 'agent') : 'orchestrator';
$conversationId = input_int($_POST, 'conversation_id');
if ($conversationId && !ai_conversation($user, $conversationId)) $fail('Conversation not found.', 404);

session_write_close(); // other pages must not wait for this answer
ignore_user_abort(true);
set_time_limit(300);
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('X-Accel-Buffering: no');
header('Content-Encoding: none');
while (ob_get_level()) ob_end_flush();

$emit = function (string $event, array $data): void {
    echo "event: $event\ndata: " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n\n";
    flush();
};
try {
    ai_chat($user, $conversationId, $text, ['mode' => $mode, 'agent' => $agent, 'page' => mb_substr(input($_POST, 'page'), 0, 200), 'file' => $file, 'voice' => input($_POST, 'voice') === '1'], $emit);
} catch (Throwable $e) {
    error_log('ai_chat api: ' . $e->getMessage());
    $emit('error', ['message' => 'The copilot could not answer. Details are in the server log.']);
}
