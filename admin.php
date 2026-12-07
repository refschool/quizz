<?php
require __DIR__ . '/auth.php';

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['logout'])) {
        logout();
    } elseif (!login((string) ($_POST['user'] ?? ''), (string) ($_POST['password'] ?? ''))) {
        $error = adminCredentials() === null
            ? 'Identifiants admin absents du fichier .env'
            : 'Identifiant ou mot de passe incorrect';
    }
    if ($error === null) {
        // redirection après POST : un rechargement ne renvoie pas le formulaire
        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    }
}
session_write_close();
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="live.css">
    <script src="live.js"></script>
    <title>Quizz live - pilotage</title>
</head>

<body>
<?php if (!isAdmin()): ?>
    <div class="container py-4" style="max-width: 400px">
        <h1 class="fs-3">Connexion formateur</h1>
        <form method="post">
            <input class="form-control mb-2" name="user" placeholder="Identifiant" autocomplete="username" required autofocus>
            <input class="form-control mb-2" name="password" type="password" placeholder="Mot de passe" autocomplete="current-password" required>
            <button class="btn btn-primary w-100">Se connecter</button>
        </form>
        <?php if ($error !== null): ?>
            <p class="text-danger mt-3"><?= htmlspecialchars($error) ?></p>
        <?php endif ?>
    </div>
</body>

</html>
<?php exit; endif ?>
    <div class="container py-4">
        <form method="post" class="text-end">
            <button class="btn btn-link btn-sm" name="logout" value="1">Se déconnecter</button>
        </form>
        <div id="setup">
            <h1>Quizz live : pilotage</h1>
            <p>La première question est lancée dès le démarrage.</p>
            <button class="btn btn-primary" id="createBtn">Démarrer la session</button>
            <p id="setupError" class="text-danger mt-3"></p>
        </div>

        <div id="dashboard" hidden>
            <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                <a class="btn btn-outline-primary" id="projectionLink" target="_blank">Ouvrir l'écran de projection</a>
                <button class="btn btn-success" id="revealBtn">Révéler</button>
                <button class="btn btn-danger" id="stopBtn">Arrêter le quiz</button>
                <span class="ms-auto fs-5" id="status"></span>
            </div>
            <p id="error" class="text-danger"></p>

            <div class="row g-4">
                <div class="col-lg-6">
                    <p class="text-muted mb-1" id="progress"></p>
                    <h2 class="question-text fs-4" id="questionText"></h2>
                    <p id="voters"></p>
                    <div id="bars"></div>
                </div>
                <div class="col-lg-6">
                    <h3 class="fs-5">Questions</h3>
                    <div class="list-group" id="questionList"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        const params = new URL(location.href).searchParams
        let sid = params.get('s')

        document.querySelector('#createBtn').addEventListener('click', async (e) => {
            e.target.disabled = true
            try {
                sid = (await api('create', { hash: params.get('hash') ?? '' })).s
                history.replaceState(null, '', `?s=${sid}`)
                startDashboard()
            } catch (err) {
                document.querySelector('#setupError').textContent = err.message
                e.target.disabled = false
            }
        })

        function startDashboard() {
            document.querySelector('#setup').hidden = true
            document.querySelector('#dashboard').hidden = false
            document.querySelector('#projectionLink').href = `live.php?s=${sid}`
            refresh()
            setInterval(refresh, 1500)
        }

        async function refresh() {
            let state
            try {
                state = await api('admin_state', null, '&view=admin')
                document.querySelector('#error').textContent = ''
            } catch (err) {
                document.querySelector('#error').textContent = err.message
                return
            }
            const q = state.question
            document.querySelector('#status').textContent = state.ended
                ? 'Quiz terminé'
                : `${state.participants} participant(s)` + (state.revealed ? ' · correction révélée' : '')
            document.querySelector('#revealBtn').disabled = state.ended || state.revealed
            document.querySelector('#stopBtn').disabled = state.ended
            document.querySelector('#progress').textContent = `Question ${state.current + 1} / ${state.total}`
            document.querySelector('#questionText').textContent = q.question
            document.querySelector('#voters').textContent = `${state.voters} réponse(s) sur ${state.participants} participant(s)`
            renderBars(document.querySelector('#bars'), q.answers, state.voters)
            renderQuestionList(state)
        }

        let listKey = null

        function renderQuestionList(state) {
            // reconstruire la liste à chaque polling ferait perdre un clic en cours
            const key = JSON.stringify([state.current, state.ended, state.questions])
            if (key === listKey) return
            listKey = key
            document.querySelector('#questionList').replaceChildren(...state.questions.map((item, i) => {
                const button = document.createElement('button')
                button.type = 'button'
                button.className = 'list-group-item list-group-item-action d-flex gap-2 align-items-start'
                if (i === state.current) button.classList.add('active')
                button.disabled = state.ended
                const text = document.createElement('span')
                text.className = 'question-item flex-grow-1'
                text.textContent = `${i + 1}. ${item.question}`
                button.append(text)
                if (i === state.current || item.asked) {
                    const badge = document.createElement('span')
                    badge.className = 'badge text-bg-secondary'
                    badge.textContent = i === state.current ? 'en cours' : `posée · ${item.voters} rép.`
                    button.append(badge)
                }
                button.addEventListener('click', () => command('goto', { index: i }))
                return button
            }))
        }

        async function command(name, body = {}) {
            try {
                await api(name, body)
                await refresh()
            } catch (err) {
                document.querySelector('#error').textContent = err.message
            }
        }

        document.querySelector('#revealBtn').addEventListener('click', () => command('reveal'))
        document.querySelector('#stopBtn').addEventListener('click', () => {
            if (confirm('Arrêter le quiz ? Les stagiaires ne pourront plus répondre.')) command('stop')
        })

        if (sid) startDashboard()
    </script>
</body>

</html>
