// code partagé par admin.php, live.php et vote.php : sid doit être défini par la page
async function api(action, body, query = '') {
    const options = body ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : {}
    const response = await fetch(`live_api.php?action=${action}&s=${encodeURIComponent(sid ?? '')}${query}`, options)
    const data = await response.json().catch(() => ({}))
    if (!response.ok) throw new Error(data.error ?? `Erreur ${response.status}`)
    return data
}

// histogramme horizontal ; sans comptes (count null), n'affiche que les intitulés
function renderBars(container, answers, voters) {
    const max = Math.max(1, voters)
    container.replaceChildren(...answers.map(a => {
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
