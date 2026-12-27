// Charts (Chart.js, bundled). Loaded by window.scoutChart in app.js, only on pages that draw one.
import { BarController, BarElement, CategoryScale, Chart, Legend, LinearScale, Tooltip } from 'chart.js'

Chart.register(BarController, BarElement, CategoryScale, Legend, LinearScale, Tooltip)

const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(`--color-${name}`).trim()
const rupees = (value, digits = 0) => '₹' + new Intl.NumberFormat('en-IN', { minimumFractionDigits: digits, maximumFractionDigits: digits }).format(value)

// Stacked columns of rupees per month (the whole column is the total): { labels, series: [{ label, color (a chart token), data }] }, one series per platform.
export function draw(el, { labels, series }) {
    Chart.getChart(el)?.destroy()
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily
    Chart.defaults.color = token('muted-foreground')

    return new Chart(el, {
        type: 'bar',
        data: {
            labels,
            datasets: series.map(({ label, color, data }) => ({ label, data, backgroundColor: token(color), borderRadius: 4, borderWidth: { top: 1 }, borderColor: token('card'), maxBarThickness: 32 })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: still ? false : { duration: 300 },
            interaction: { mode: 'index', intersect: false },
            scales: {
                x: { stacked: true, grid: { display: false }, border: { color: token('border') } },
                y: { stacked: true, beginAtZero: true, grid: { color: token('border') }, border: { display: false }, ticks: { maxTicksLimit: 6, callback: (value) => rupees(value) } },
            },
            plugins: {
                legend: { display: series.length > 1, position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                tooltip: {
                    callbacks: {
                        label: (item) => ` ${item.dataset.label}: ${rupees(item.parsed.y, 2)}`,
                        footer: (items) => (items.length > 1 ? `Total: ${rupees(items.reduce((sum, item) => sum + item.parsed.y, 0), 2)}` : ''),
                    },
                },
            },
        },
    })
}
