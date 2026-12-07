<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="live.css">
    <script src="qrcode/qrcode.js"></script>
    <script src="live.js"></script>
    <title>Quizz live</title>
</head>

<body>
    <!-- écran projeté : aucune commande ici, le pilotage se fait dans admin.php -->
    <div class="container py-4">
        <div class="row g-4">
            <div class="col-md-4 text-center">
                <div id="qrcode" class="d-inline-block"></div>
                <p class="mt-2"><a id="joinLink" target="_blank"></a></p>
                <p class="fs-4"><strong id="participants">0</strong> participant(s)</p>
            </div>
            <div class="col-md-8">
                <p class="text-muted" id="progress"></p>
                <h2 class="question-text" id="questionText"></h2>
                <p class="fs-5" id="voters"></p>
                <div id="bars"></div>
                <p id="error" class="text-danger mt-3"></p>
            </div>
        </div>
    </div>

    <script>
        const sid = new URL(location.href).searchParams.get('s')

        async function refresh() {
            let state
            try {
                state = await api('admin_state', null, '&view=projection')
                document.querySelector('#error').textContent = ''
            } catch (err) {
                document.querySelector('#error').textContent = err.message
                return
            }
            document.querySelector('#participants').textContent = state.participants
            if (state.ended) {
                document.querySelector('#progress').textContent = ''
                document.querySelector('#questionText').textContent = 'Quiz terminé, merci !'
                document.querySelector('#voters').textContent = ''
                document.querySelector('#bars').replaceChildren()
                return
            }
            const q = state.question
            document.querySelector('#progress').textContent = `Question ${state.current + 1} / ${state.total}`
            document.querySelector('#questionText').textContent = q.question
            document.querySelector('#voters').textContent = `${state.voters} réponse(s) sur ${state.participants} participant(s)`
            renderBars(document.querySelector('#bars'), q.answers, state.voters)
        }

        if (sid) {
            const joinUrl = new URL(`vote.php?s=${sid}`, location.href).href
            new QRCode(document.querySelector('#qrcode'), { text: joinUrl, width: 280, height: 280 })
            const link = document.querySelector('#joinLink')
            link.href = joinUrl
            link.textContent = joinUrl
            refresh()
            setInterval(refresh, 1500)
        } else {
            document.querySelector('#questionText').textContent = 'Démarrez une session depuis admin.php?hash=…'
        }
    </script>
</body>

</html>
