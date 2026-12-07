<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="live.css">
    <script src="qrcode/qrcode.js"></script>
    <title>Quizz live - formateur</title>
</head>

<body>
    <div class="container py-4">
        <div id="setup">
            <h1>Quizz live</h1>
            <button class="btn btn-primary" id="createBtn">Démarrer la session</button>
            <p id="setupError" class="text-danger mt-3"></p>
        </div>

        <div id="dashboard" class="row g-4" hidden>
            <div class="col-md-4 text-center">
                <div id="qrcode" class="d-inline-block"></div>
                <p class="mt-2"><a id="joinLink" target="_blank"></a></p>
                <p class="fs-4"><strong id="participants">0</strong> participant(s)</p>
            </div>
            <div class="col-md-8">
                <p class="text-muted" id="progress"></p>
                <h2 class="question-text" id="questionText">En attente : les stagiaires scannent le QR code.</h2>
                <p class="fs-5" id="voters"></p>
                <div id="bars"></div>
                <div class="mt-4 d-flex gap-2">
                    <button class="btn btn-outline-secondary" id="prevBtn">Précédente</button>
                    <button class="btn btn-primary" id="nextBtn">Commencer</button>
                    <button class="btn btn-success" id="revealBtn">Révéler</button>
                </div>
                <p id="error" class="text-danger mt-3"></p>
            </div>
        </div>
    </div>

    <script>
        const params = new URL(location.href).searchParams
        let sid = params.get('s')
        let state = null

        async function api(action, body) {
            const options = body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {}
            const response = await fetch(`live_api.php?action=${action}&s=${sid ?? ''}`, options)
            const data = await response.json().catch(() => ({}))
            if (!response.ok) throw new Error(data.error ?? `Erreur ${response.status}`)
            return data
        }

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
            const joinUrl = new URL(`vote.php?s=${sid}`, location.href).href
            new QRCode(document.querySelector('#qrcode'), { text: joinUrl, width: 280, height: 280 })
            const link = document.querySelector('#joinLink')
            link.href = joinUrl
            link.textContent = joinUrl
            refresh()
            setInterval(refresh, 1500)
        }

        async function refresh() {
            try {
                state = await api('admin_state')
                render()
                document.querySelector('#error').textContent = ''
            } catch (err) {
                document.querySelector('#error').textContent = err.message
            }
        }

        function render() {
            const q = state.question
            document.querySelector('#participants').textContent = state.participants
            document.querySelector('#progress').textContent = q ? `Question ${state.current + 1} / ${state.total}` : ''
            document.querySelector('#prevBtn').disabled = state.current <= 0
            document.querySelector('#nextBtn').disabled = state.current >= state.total - 1
            document.querySelector('#nextBtn').textContent = state.current < 0 ? 'Commencer' : 'Suivante'
            document.querySelector('#revealBtn').disabled = !q || state.revealed
            if (!q) return

            document.querySelector('#questionText').textContent = q.question
            document.querySelector('#voters').textContent = `${state.voters} réponse(s) sur ${state.participants} participant(s)`
            const max = Math.max(1, state.voters)
            document.querySelector('#bars').replaceChildren(...q.answers.map(a => {
                const row = document.createElement('div')
                row.className = 'bar-row' + (a.correct === true ? ' correct' : '')
                const label = document.createElement('div')
                label.className = 'bar-label'
                label.textContent = a.texte
                row.append(label)
                if (a.count === null) return row
                const track = document.createElement('div')
                track.className = 'bar-track'
                const fill = document.createElement('div')
                fill.className = 'bar-fill'
                fill.style.width = `${a.count / max * 100}%`
                const count = document.createElement('span')
                count.className = 'bar-count'
                count.textContent = a.count
                track.append(fill, count)
                row.append(track)
                return row
            }))
        }

        async function action(name, body = {}) {
            try {
                await api(name, body)
                await refresh()
            } catch (err) {
                document.querySelector('#error').textContent = err.message
            }
        }

        document.querySelector('#prevBtn').addEventListener('click', () => action('goto', { index: state.current - 1 }))
        document.querySelector('#nextBtn').addEventListener('click', () => action('goto', { index: state.current + 1 }))
        document.querySelector('#revealBtn').addEventListener('click', () => action('reveal'))

        if (sid) startDashboard()
    </script>
</body>

</html>
