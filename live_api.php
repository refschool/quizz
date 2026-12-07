<?php
/** API du quiz live : session créée par le formateur, rejointe par QR code, stockée dans live_data/<id>.json */

session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
header('Content-Type: application/json');

const QCM_API = 'https://qcm.jedeploiemonappli.com/api.php';
const DATA_DIR = __DIR__ . '/live_data';

function reply(int $code, array $data = []): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fetchQcm(array $query): ?array
{
    // sans User-Agent, le pare-feu o2switch répond 429
    $context = stream_context_create(['http' => ['timeout' => 10, 'user_agent' => 'quizz-live']]);
    $body = @file_get_contents(QCM_API . '?' . http_build_query($query), false, $context);
    $data = $body === false ? null : json_decode($body, true);
    return is_array($data) ? $data : null;
}

function loadQuestions(string $hash): ?array
{
    $hashes = fetchQcm(['action' => 'get_question_array', 'questionnaire_hash' => $hash]);
    if (!$hashes) {
        return null;
    }
    $questions = [];
    foreach ($hashes as $questionHash) {
        $rows = is_string($questionHash) ? fetchQcm(['action' => 'get_single_question', 'question_hash' => $questionHash]) : null;
        if (!$rows) {
            return null;
        }
        $questions[] = [
            'question' => $rows[0]['question'],
            'type' => $rows[0]['type'],
            'answers' => array_map(fn($r) => ['id' => (int) $r['id'], 'texte' => $r['texte'], 'correct' => (bool) $r['correct']], $rows),
        ];
    }
    return $questions;
}

function sessionFile(string $sid): string
{
    if (!preg_match('/^[a-f0-9]{32}$/', $sid)) {
        reply(400, ['error' => 'Session invalide']);
    }
    return DATA_DIR . "/$sid.json";
}

/** lit la session sous verrou exclusif, applique $fn(&$live), réécrit si modifiée */
function withLive(string $sid, callable $fn): ?array
{
    $fh = @fopen(sessionFile($sid), 'r+');
    if (!$fh) {
        reply(404, ['error' => 'Session inconnue']);
    }
    flock($fh, LOCK_EX);
    $live = json_decode(stream_get_contents($fh), true);
    $before = $live;
    $result = $fn($live);
    if ($live !== $before) {
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($live, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        fflush($fh);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $result;
}

function requireAdmin(string $sid): void
{
    if (empty($_SESSION['admin'][$sid])) {
        reply(403, ['error' => 'Réservé au formateur']);
    }
}

function requireRunning(array $live): void
{
    if ($live['ended'] ?? false) {
        reply(409, ['error' => 'Le quiz est terminé']);
    }
}

function currentQuestion(array $live): ?array
{
    return $live['questions'][$live['current']] ?? null;
}

$action = $_GET['action'] ?? '';
$sid = (string) ($_GET['s'] ?? '');
$in = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // un formulaire tiers ne peut pas envoyer de JSON sans preflight CORS
    if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        reply(415, ['error' => 'JSON attendu']);
    }
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) {
        reply(400, ['error' => 'JSON invalide']);
    }
} elseif ($action !== 'state' && $action !== 'admin_state') {
    reply(405, ['error' => 'POST attendu']);
}

match ($action) {
    'create' => (function () use ($in) {
        $hash = (string) ($in['hash'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $hash)) {
            reply(400, ['error' => 'Hash de questionnaire invalide']);
        }
        $questions = loadQuestions($hash);
        if (!$questions) {
            reply(502, ['error' => 'Questionnaire introuvable ou API indisponible']);
        }
        is_dir(DATA_DIR) || mkdir(DATA_DIR, 0775, true);
        $sid = bin2hex(random_bytes(16));
        $live = [
            'hash' => $hash,
            'created' => date('c'),
            'questions' => $questions,
            'current' => 0,
            'asked' => [0],
            'revealed' => false,
            'ended' => false,
            'participants' => [],
            'votes' => [],
        ];
        file_put_contents(sessionFile($sid), json_encode($live, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
        $_SESSION['admin'][$sid] = true;
        reply(201, ['s' => $sid]);
    })(),

    'admin_state' => (function () use ($sid) {
        requireAdmin($sid);
        session_write_close();
        // masqué par défaut : seul admin.php demande la répartition avant révélation, pour ne pas influencer les votes
        $projection = ($_GET['view'] ?? '') !== 'admin';
        reply(200, withLive($sid, function (array &$live) use ($projection) {
            $q = currentQuestion($live);
            $votes = $live['votes'][$live['current']] ?? [];
            $counts = array_count_values(array_merge([], ...array_values($votes)));
            $hidden = $projection && !$live['revealed'];
            $asked = $live['asked'] ?? [];
            return [
                'participants' => count($live['participants']),
                'current' => $live['current'],
                'total' => count($live['questions']),
                'revealed' => $live['revealed'],
                'ended' => $live['ended'] ?? false,
                'voters' => count($votes),
                'questions' => $projection ? null : array_map(fn($i, $item) => [
                    'question' => $item['question'],
                    'asked' => in_array($i, $asked, true),
                    'voters' => count($live['votes'][$i] ?? []),
                ], array_keys($live['questions']), $live['questions']),
                'question' => $q === null ? null : [
                    'question' => $q['question'],
                    'type' => $q['type'],
                    'answers' => array_map(fn($a) => [
                        'id' => $a['id'],
                        'texte' => $a['texte'],
                        'count' => $hidden ? null : $counts[$a['id']] ?? 0,
                        'correct' => $hidden ? null : $a['correct'],
                    ], $q['answers']),
                ],
            ];
        }));
    })(),

    'goto' => (function () use ($sid, $in) {
        requireAdmin($sid);
        session_write_close();
        $index = $in['index'] ?? null;
        withLive($sid, function (array &$live) use ($index) {
            requireRunning($live);
            if (!is_int($index) || $index < 0 || $index >= count($live['questions'])) {
                reply(400, ['error' => 'Question inexistante']);
            }
            $live['current'] = $index;
            $live['revealed'] = false;
            $live['asked'] = array_values(array_unique([...$live['asked'] ?? [], $index]));
        });
        reply(200);
    })(),

    'reveal' => (function () use ($sid) {
        requireAdmin($sid);
        session_write_close();
        withLive($sid, function (array &$live) {
            requireRunning($live);
            if ($live['current'] < 0) {
                reply(409, ['error' => 'Aucune question en cours']);
            }
            $live['revealed'] = true;
        });
        reply(200);
    })(),

    'stop' => (function () use ($sid) {
        requireAdmin($sid);
        session_write_close();
        withLive($sid, function (array &$live) {
            $live['ended'] = true;
        });
        reply(200);
    })(),

    'state' => (function () use ($sid) {
        sessionFile($sid);
        $pid = $_SESSION['pid'][$sid] ??= bin2hex(random_bytes(8));
        session_write_close();
        reply(200, withLive($sid, function (array &$live) use ($pid) {
            $live['participants'][$pid] = true;
            $q = currentQuestion($live);
            return [
                'current' => $live['current'],
                'total' => count($live['questions']),
                'revealed' => $live['revealed'],
                'ended' => $live['ended'] ?? false,
                'myVote' => $live['votes'][$live['current']][$pid] ?? null,
                'question' => $q === null ? null : [
                    'question' => $q['question'],
                    'type' => $q['type'],
                    'answers' => array_map(fn($a) => [
                        'id' => $a['id'],
                        'texte' => $a['texte'],
                        'correct' => $live['revealed'] ? $a['correct'] : null,
                    ], $q['answers']),
                ],
            ];
        }));
    })(),

    'vote' => (function () use ($sid, $in) {
        $pid = $_SESSION['pid'][$sid] ?? null;
        session_write_close();
        if ($pid === null) {
            reply(403, ['error' => 'Scannez le QR code pour participer']);
        }
        $answers = $in['answers'] ?? null;
        withLive($sid, function (array &$live) use ($pid, $in, $answers) {
            requireRunning($live);
            $q = currentQuestion($live);
            if ($q === null || ($in['question'] ?? null) !== $live['current']) {
                reply(409, ['error' => 'Cette question n\'est plus en cours']);
            }
            if ($live['revealed']) {
                reply(409, ['error' => 'La correction est déjà affichée']);
            }
            if (isset($live['votes'][$live['current']][$pid])) {
                reply(409, ['error' => 'Vous avez déjà répondu']);
            }
            $validIds = array_column($q['answers'], 'id');
            if (!is_array($answers) || $answers === [] || array_filter($answers, fn($a) => !is_int($a))
                || count($answers) !== count(array_unique($answers)) || array_diff($answers, $validIds) !== []
                || ($q['type'] === 'single' && count($answers) !== 1)) {
                reply(400, ['error' => 'Réponse invalide']);
            }
            $live['votes'][$live['current']][$pid] = $answers;
        });
        reply(201);
    })(),

    default => reply(404, ['error' => 'Action inconnue']),
};
