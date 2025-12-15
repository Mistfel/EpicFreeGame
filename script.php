<?php
declare(strict_types=1);

$PAGE_URL   = 'https://www.pcgamer.com/epic-games-store-free-games-list/';
$WEBHOOK    = getenv('DISCORD_WEBHOOK') ?: '';
$STATE_FILE = '/data/state.json';

if ($WEBHOOK === '') {
    fwrite(STDERR, "Missing DISCORD_WEBHOOK env var.\n");
    exit(1);
}

function loadState(string $file): array {
    if (!file_exists($file)) return [];
    $json = file_get_contents($file);
    if ($json === false) return [];
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function saveState(string $file, array $state): void {
    if (!is_dir(dirname($file))) {
        @mkdir(dirname($file), 0777, true);
    }
    file_put_contents($file, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function httpGet(string $url): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_USERAGENT      => 'epic-free-game-bot/1.0 (+local docker)',
    ]);
    $body = curl_exec($ch);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException("GET failed: $err");
    }
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) {
        throw new RuntimeException("GET returned HTTP $code");
    }
    return $body;
}

function postDiscord(string $webhook, string $content): void {
    $ch = curl_init($webhook);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode(['content' => $content], JSON_UNESCAPED_SLASHES),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $resp = curl_exec($ch);
    if ($resp === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException("Discord POST failed: $err");
    }
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    // Discord webhooks usually return 204 No Content on success
    if (!in_array($code, [200, 204], true)) {
        throw new RuntimeException("Discord POST returned HTTP $code: $resp");
    }
}

function extractThisWeeksGame(string $html): array {
    // Parse HTML
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();

    $xpath = new DOMXPath($dom);

    // Find <h2> that contains "What's free on the Epic Store this week?"
    // Then grab the first <a> inside it (game title + link).
    $nodes = $xpath->query("//h2[contains(translate(normalize-space(.), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'), \"what's free on the epic store this week?\")]//a[1]");
    if (!$nodes || $nodes->length === 0) {
        throw new RuntimeException("Could not find the 'this week' heading/link. Page layout may have changed.");
    }

    /** @var DOMElement $a */
    $a = $nodes->item(0);
    $title = trim($a->textContent);
    $href  = $a->getAttribute('href');

    if ($title === '' || $href === '') {
        throw new RuntimeException("Found link but missing title/href.");
    }

    return [$title, $href];
}

try {
    $state = loadState($STATE_FILE);

    $html = httpGet($PAGE_URL);
    [$title, $link] = extractThisWeeksGame($html);

    $fingerprint = hash('sha256', $title . '|' . $link);

    if (($state['last'] ?? '') === $fingerprint) {
        echo "No change.\n";
        exit(0);
    }

    $msg = "🎁 **Epic free game (via PC Gamer):** {$title}\n{$link}";
    postDiscord($WEBHOOK, $msg);

    $state['last'] = $fingerprint;
    saveState($STATE_FILE, $state);

    echo "Posted.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
