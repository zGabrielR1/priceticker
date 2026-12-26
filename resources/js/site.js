const token = document.querySelector('meta[name="csrf-token"]')?.content
const brl = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })

// Search dialog, opened from the header or with Ctrl/Cmd + K.
const dialog = document.getElementById('search-dialog')
if (dialog) {
    const input = dialog.querySelector('input')
    const list = dialog.querySelector('[data-results]')
    const empty = list.innerHTML
    let timer
    let request

    const open = () => { if (! dialog.open) dialog.showModal(); input.focus(); input.select() }
    document.querySelectorAll('[data-open-search]').forEach((button) => button.addEventListener('click', open))
    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault()
            open()
        }
    })
    dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close() })

    const note = (text) => {
        const line = document.createElement('p')
        line.className = 'px-4 py-6 text-center text-sm text-soft'
        line.textContent = text
        list.replaceChildren(line)
    }
    // Titles come from stores, so they are only ever set as text.
    const row = (item) => {
        const link = document.createElement('a')
        link.href = item.url
        link.className = 'flex items-center gap-3 rounded-lg px-3 py-2 hover:bg-raised focus-visible:bg-raised'
        const image = document.createElement('img')
        image.alt = ''
        image.referrerPolicy = 'no-referrer'
        image.className = 'size-11 shrink-0 rounded-md bg-white object-contain p-0.5'
        if (item.image) image.src = item.image
        const text = document.createElement('span')
        text.className = 'min-w-0 flex-1'
        const title = document.createElement('span')
        title.className = 'line-clamp-2 text-sm'
        title.textContent = item.title
        const category = document.createElement('span')
        category.className = 'text-xs text-soft'
        category.textContent = item.category
        const price = document.createElement('span')
        price.className = 'price shrink-0 text-sm'
        price.textContent = item.price
        text.append(title, category)
        link.append(image, text, price)
        return link
    }
    input.addEventListener('input', () => {
        clearTimeout(timer)
        request?.abort()
        const term = input.value.trim()
        if (term.length < 2) {
            list.innerHTML = empty
            return
        }
        timer = setTimeout(async () => {
            request = new AbortController()
            try {
                const response = await fetch(`${dialog.dataset.url}?q=${encodeURIComponent(term)}`, { headers: { Accept: 'application/json' }, signal: request.signal })
                if (! response.ok) throw new Error()
                const items = await response.json()
                items.length ? list.replaceChildren(...items.map(row)) : note('Nenhum produto encontrado. Tente o modelo, como "RTX 5070".')
            } catch (error) {
                if (error.name !== 'AbortError') note('A busca falhou. Pressione Enter para tentar na página de resultados.')
            }
        }, 200)
    })
}

// Favorite hearts. Without JavaScript the form still works.
document.addEventListener('submit', async (event) => {
    const form = event.target.closest('form[data-favorite]')
    if (! form) return
    event.preventDefault()
    const button = form.querySelector('button')
    const active = button.getAttribute('aria-pressed') === 'true'
    button.disabled = true
    try {
        const response = await fetch(form.action, {
            method: active ? 'DELETE' : 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
        })
        if (response.status === 401) {
            window.location = form.dataset.login
            return
        }
        if (! response.ok) throw new Error()
        button.setAttribute('aria-pressed', String(! active))
        button.setAttribute('aria-label', active ? 'Adicionar aos favoritos' : 'Remover dos favoritos')
    } catch {
        window.location.reload()
    } finally {
        button.disabled = false
    }
})

// Filters apply as soon as one changes.
document.querySelectorAll('form[data-auto-submit]').forEach((form) => {
    // The fields sit outside the form element and point to it by id.
    const fields = [...form.elements]
    fields.forEach((field) => field.addEventListener('change', () => form.requestSubmit()))
    form.addEventListener('submit', () => {
        fields.forEach((input) => { if (input.value === '') input.disabled = true })
    })
})

document.querySelectorAll('img[data-fallback]').forEach((image) => {
    const hide = () => { image.style.visibility = 'hidden' }
    image.complete && image.naturalWidth === 0 ? hide() : image.addEventListener('error', hide)
})

const canvas = document.getElementById('price-history')
if (canvas) {
    // Only product pages have a chart, so only they load the library.
    const { Chart, LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip } = await import('chart.js')
    Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip)
    const { days, stores } = JSON.parse(document.getElementById('price-history-data').textContent)
    const few = days.length < 15
    const label = (day) => day.split('-').reverse().slice(0, 2).join('/')
    const crosshair = {
        id: 'crosshair',
        beforeDatasetsDraw(chart) {
            const active = chart.tooltip?.getActiveElements()
            if (! active?.length) return
            const { ctx, chartArea } = chart
            ctx.save()
            ctx.strokeStyle = '#52525b'
            ctx.beginPath()
            ctx.moveTo(active[0].element.x, chartArea.top)
            ctx.lineTo(active[0].element.x, chartArea.bottom)
            ctx.stroke()
            ctx.restore()
        },
    }
    new Chart(canvas, {
        type: 'line',
        plugins: [crosshair],
        data: {
            labels: days,
            datasets: Object.values(stores).map((store) => ({
                label: store.name,
                data: store.prices,
                borderColor: store.color,
                backgroundColor: store.color,
                borderWidth: 2,
                stepped: true,
                pointRadius: few ? 4 : 0,
                pointHoverRadius: 5,
                pointBorderColor: '#111113',
                pointBorderWidth: few ? 2 : 0,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                tooltip: {
                    backgroundColor: '#1b1b1f', borderColor: '#3f3f46', borderWidth: 1, padding: 10, boxPadding: 4, usePointStyle: true,
                    callbacks: { title: (items) => days[items[0].dataIndex].split('-').reverse().join('/'), label: (item) => ` ${item.dataset.label}: ${brl.format(item.parsed.y)}` },
                },
            },
            scales: {
                x: { grid: { display: false }, border: { color: '#27272a' }, ticks: { color: '#a1a1aa', maxTicksLimit: 8, maxRotation: 0, callback: (_, index) => label(days[index]) } },
                y: { grid: { color: '#1f1f23' }, border: { display: false }, grace: '10%', ticks: { color: '#a1a1aa', maxTicksLimit: 6, callback: (value) => brl.format(value).replace(/,00$/, '') } },
            },
        },
    })
}
