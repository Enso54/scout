// Livewire includes Alpine.js; page scripts go here.

// Desktop sidebar: collapse to icons or expand. The choice is kept in a cookie (App\Support\Sidebar), so the server
// draws the right width on the next page load.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-sidebar-toggle]')
    const sidebar = document.getElementById('sidebar')
    if (!button || !sidebar) return
    const collapsed = !sidebar.hasAttribute('data-collapsed')
    sidebar.toggleAttribute('data-collapsed', collapsed)
    button.setAttribute('aria-expanded', String(!collapsed))
    document.cookie = `scout_sidebar=${collapsed ? 'collapsed' : 'expanded'}; path=/; max-age=31536000; samesite=lax`
})

// Charts: Chart.js is a separate file, fetched from this site only when a page draws a chart.
window.scoutChart = async (el, data) => {
    const { draw } = await import('./charts.js')
    if (el.isConnected) draw(el, data)
}
