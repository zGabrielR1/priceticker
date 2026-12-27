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

// Selects apply at once; the filter menus have their own button, so several values fit one visit.
document.querySelectorAll('form[data-filters]').forEach((form) => {
    form.querySelectorAll('[data-submit]').forEach((field) => field.addEventListener('change', () => form.requestSubmit()))
    form.addEventListener('submit', () => {
        form.querySelectorAll('input').forEach((input) => { if (input.value === '') input.disabled = true })
    })
})
// The browser may restore the page with those empty fields still disabled.
window.addEventListener('pageshow', () => document.querySelectorAll('form[data-filters] input:disabled').forEach((input) => { input.disabled = false }))

// Menus close on a click elsewhere or with Escape.
const menus = 'details[data-menu][open], details.pill[open]'
document.addEventListener('click', (event) => document.querySelectorAll(menus).forEach((menu) => { if (! menu.contains(event.target)) menu.open = false }))
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return
    document.querySelectorAll(menus).forEach((menu) => {
        menu.open = false
        menu.querySelector('summary').focus()
    })
})

// Products picked to compare. The choice stays in this browser and holds one category at a time.
const bar = document.getElementById('compare-bar')
if (bar) {
    const read = () => {
        try {
            const saved = JSON.parse(localStorage.getItem('compare'))
            return Array.isArray(saved?.slugs) ? saved : { category: null, slugs: [] }
        } catch { return { category: null, slugs: [] } }
    }
    const buttons = document.querySelectorAll('[data-compare]')
    const link = bar.querySelector('a')
    const limit = Number(bar.dataset.limit)
    const show = (note = '') => {
        const { slugs } = read()
        buttons.forEach((button) => {
            button.hidden = false
            button.setAttribute('aria-pressed', String(slugs.includes(button.dataset.compare)))
        })
        bar.hidden = slugs.length === 0 || location.pathname === new URL(bar.dataset.url).pathname
        bar.querySelector('p').textContent = note || (slugs.length === 1 ? '1 produto. Escolha mais um.' : `${slugs.length} de ${limit} produtos`)
        link.href = `${bar.dataset.url}?p=${slugs.map(encodeURIComponent).join(',')}`
        link.classList.toggle('hidden', slugs.length < 2)
    }
    const save = (category, slugs, note) => {
        try { localStorage.setItem('compare', JSON.stringify({ category, slugs })) } catch { /* Storage can be off. */ }
        show(note)
    }
    buttons.forEach((button) => button.addEventListener('click', () => {
        const { compare: slug, category } = button.dataset
        const current = read()
        if (current.slugs.includes(slug)) return save(category, current.slugs.filter((item) => item !== slug))
        if (current.category !== category) return save(category, [slug], current.slugs.length ? 'Nova comparação: só vale a mesma categoria.' : '')
        if (current.slugs.length >= limit) return show(`O limite é ${limit} produtos.`)
        save(category, [...current.slugs, slug])
    }))
    document.querySelectorAll('[data-compare-remove]').forEach((item) => item.addEventListener('click', () => {
        const current = read()
        save(current.category, current.slugs.filter((slug) => slug !== item.dataset.compareRemove))
    }))
    bar.querySelector('button').addEventListener('click', () => save(null, []))
    window.addEventListener('pageshow', () => show())
    show()
}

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
                pointBorderColor: '#191919',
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
                    backgroundColor: '#262626', borderColor: '#3f3f46', borderWidth: 1, padding: 10, boxPadding: 4, usePointStyle: true,
                    callbacks: { title: (items) => days[items[0].dataIndex].split('-').reverse().join('/'), label: (item) => ` ${item.dataset.label}: ${brl.format(item.parsed.y)}` },
                },
            },
            scales: {
                x: { grid: { display: false }, border: { color: '#333333' }, ticks: { color: '#a1a1aa', maxTicksLimit: 8, maxRotation: 0, callback: (_, index) => label(days[index]) } },
                y: { grid: { color: '#262626' }, border: { display: false }, grace: '10%', ticks: { color: '#a1a1aa', maxTicksLimit: 6, callback: (value) => brl.format(value).replace(/,00$/, '') } },
            },
        },
    })
}
