<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="live.css">
    <title>Quizz live</title>
</head>

<body>
    <div class="container py-4">
        <p class="text-muted" id="progress"></p>
        <h1 class="question-text fs-4" id="questionText">Connexion…</h1>
        <form id="answers"></form>
        <button class="btn btn-primary mt-3" id="voteBtn" hidden disabled>Valider</button>
        <p class="mt-3" id="message"></p>
    </div>

    <script>
        const sid = new URL(location.href).searchParams.get('s') ?? ''
        const form = document.querySelector('#answers')
        const voteBtn = document.querySelector('#voteBtn')
        const message = document.querySelector('#message')
        let state = null
        let renderedKey = null

        async function api(action, body) {
            const options = body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {}
            const response = await fetch(`live_api.php?action=${action}&s=${encodeURIComponent(sid)}`, options)
            const data = await response.json().catch(() => ({}))
            if (!response.ok) throw new Error(data.error ?? `Erreur ${response.status}`)
            return data
        }

        async function refresh() {
            try {
                state = await api('state')
            } catch (err) {
                document.querySelector('#questionText').textContent = err.message
                return
            }
            // ne redessine qu'au changement, sinon le polling effacerait la saisie en cours
            const key = `${state.current}|${state.myVote !== null}|${state.revealed}`
            if (key !== renderedKey) {
                renderedKey = key
                render()
            }
        }

        function render() {
            const q = state.question
            form.replaceChildren()
            voteBtn.hidden = true
            message.textContent = ''
            if (!q) {
                document.querySelector('#progress').textContent = ''
                document.querySelector('#questionText').textContent = 'En attente du formateur…'
                return
            }

            document.querySelector('#progress').textContent = `Question ${state.current + 1} / ${state.total}`
            document.querySelector('#questionText').textContent = q.question
            const locked = state.myVote !== null || state.revealed
            const inputType = q.type === 'single' ? 'radio' : 'checkbox'

            q.answers.forEach(a => {
                const chosen = state.myVote?.includes(a.id) ?? false
                const label = document.createElement('label')
                label.className = 'choix-live'
                if (state.revealed && a.correct) label.classList.add('correct')
                if (state.revealed && chosen && !a.correct) label.classList.add('wrong')
                const input = document.createElement('input')
                input.type = inputType
                input.name = 'answer'
                input.value = a.id
                input.checked = chosen
                input.disabled = locked
                const text = document.createElement('span')
                text.textContent = a.texte
                label.append(input, text)
                form.append(label)
            })

            if (state.revealed) {
                message.textContent = state.myVote === null ? 'Correction affichée.' : ''
            } else if (state.myVote !== null) {
                message.textContent = 'Réponse enregistrée, en attente de la correction.'
            } else {
                voteBtn.hidden = false
                voteBtn.disabled = true
            }
        }

        form.addEventListener('change', () => {
            voteBtn.disabled = form.querySelectorAll('input:checked').length === 0
        })

        voteBtn.addEventListener('click', async () => {
            voteBtn.disabled = true
            const answers = [...form.querySelectorAll('input:checked')].map(i => Number(i.value))
            try {
                await api('vote', { question: state.current, answers })
            } catch (err) {
                message.textContent = err.message
                voteBtn.disabled = false
                return
            }
            await refresh()
        })

        refresh()
        setInterval(refresh, 1500)
    </script>
</body>

</html>
