<?php
/**
 * Gemini API (generateContent over REST). Responses are decoded as objects, not arrays,
 * so a model turn can be sent back exactly as received: Gemini 3 rejects a function call
 * whose thoughtSignature is missing or altered.
 */

/** An API failure whose message is safe to show to the user. */
class AiApiError extends RuntimeException {}

/** POST to a model method. With $onChunk the reply is streamed (SSE); otherwise it is returned whole. */
function ai_gemini(string $method, array $body, ?callable $onChunk = null): ?object
{
    $cfg = ai_config();
    $url = rtrim($cfg['base_url'] ?: 'https://generativelanguage.googleapis.com', '/') . '/v1beta/models/' . rawurlencode($cfg['model']) . ":$method" . ($onChunk ? '?alt=sse' : '');
    $buffer = ''; $raw = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $cfg['api_key']],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_WRITEFUNCTION => function ($ch, string $data) use (&$buffer, &$raw, $onChunk): int {
            if (!$onChunk || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) { $raw .= $data; return strlen($data); }
            $buffer .= str_replace("\r", '', $data);
            while (($cut = strpos($buffer, "\n\n")) !== false) {
                $event = substr($buffer, 0, $cut);
                $buffer = substr($buffer, $cut + 2);
                if (preg_match('/^data: ?(.*)$/m', $event, $m) && ($chunk = json_decode($m[1])) !== null) $onChunk($chunk);
            }
            return strlen($data);
        },
    ]);
    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($ok === false) {
        error_log("gemini: $error");
        throw new AiApiError('The Gemini API could not be reached. Check the internet connection.');
    }
    if ($status !== 200) {
        $message = (string) (json_decode($raw)->error->message ?? '');
        error_log("gemini: HTTP $status " . mb_substr($message ?: $raw, 0, 500));
        throw new AiApiError(match (true) {
            $status === 401, $status === 403, str_contains($message, 'API key') => 'The Gemini API key was rejected. Check it under Settings → AI copilot.',
            $status === 429 => 'The Gemini API quota or rate limit was reached. Try again shortly.',
            $status === 404 => 'The Gemini model was not found for this API key.',
            $status >= 500 => 'The Gemini API is busy or unavailable. Try again shortly.',
            default => 'The Gemini API rejected the request. Details are in the server log.',
        });
    }
    if ($onChunk) return null;
    return json_decode($raw) ?: throw new AiApiError('The Gemini API sent an unreadable reply.');
}

/** Words spoken in a recording, for browsers without their own speech recognition. */
function ai_transcribe(string $audio, string $mime, string $lang): string
{
    $language = ['si' => 'Sinhala', 'ta' => 'Tamil'][substr($lang, 0, 2)] ?? 'English';
    $r = ai_gemini('generateContent', [
        'contents' => [['role' => 'user', 'parts' => [
            ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode($audio)]],
            ['text' => "Transcribe this recording. The speaker is probably using $language, in a garment factory ERP (order numbers look like SO-00012 or MO-00003). Output only the words spoken. If there is no speech, output nothing."],
        ]]],
        'generationConfig' => ['maxOutputTokens' => 1000, 'thinkingConfig' => ['thinkingLevel' => 'MINIMAL']],
    ]);
    $text = '';
    foreach ($r->candidates[0]->content->parts ?? [] as $p) if (isset($p->text) && empty($p->thought)) $text .= $p->text;
    return trim($text);
}
