<?php
/**
 * AI configuration. Secrets live in config/ai.local.json (web-blocked, git-ignored);
 * the GEMINI_API_KEY environment variable overrides the stored key.
 */

const AI_CONFIG_FILE = __DIR__ . '/../../config/ai.local.json';

const AI_MODEL = 'gemini-3.1-flash-lite';
const AI_THINKING = ['minimal', 'low', 'medium', 'high'];

function ai_config(bool $reload = false): array
{
    static $cfg = null;
    if ($cfg === null || $reload) {
        $file = is_file(AI_CONFIG_FILE) ? json_decode((string) file_get_contents(AI_CONFIG_FILE), true) : [];
        $cfg = array_replace_recursive([
            'api_key' => '', 'effort' => 'low', 'base_url' => '',
            'memory' => ['enabled' => true, 'url' => 'http://127.0.0.1:8420', 'token' => ''],
        ], is_array($file) ? $file : []);
        $env = getenv('GEMINI_API_KEY');
        if ($env) $cfg['api_key'] = $env;
        $cfg['model'] = AI_MODEL;
        if (!in_array($cfg['effort'], AI_THINKING, true)) $cfg['effort'] = 'low';
    }
    return $cfg;
}

/** Merge $changes into the stored file (environment overrides are never written back). */
function ai_config_save(array $changes): void
{
    $file = is_file(AI_CONFIG_FILE) ? json_decode((string) file_get_contents(AI_CONFIG_FILE), true) : [];
    $new = array_replace_recursive(is_array($file) ? $file : [], $changes);
    if (empty($new['memory']['token'])) $new['memory']['token'] = bin2hex(random_bytes(24));
    if (file_put_contents(AI_CONFIG_FILE, json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
        throw new RuntimeException('Could not write config/ai.local.json. Check folder permissions.');
    }
    ai_config(true);
}

/** True when a Gemini API key is set. Without one the copilot runs in data mode. */
function ai_live(): bool
{
    return ai_config()['api_key'] !== '' && function_exists('curl_init');
}
