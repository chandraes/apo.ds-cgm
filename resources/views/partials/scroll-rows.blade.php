<script>
function scrollRows(table, prefix, endpoint, params, more, remember = false) {
    const body = $(table.table().container()).find('.dataTables_scrollBody,.dt-scroll-body')[0];
    const retry = document.getElementById(prefix+'Retry'), loading = document.getElementById(prefix+'Loading');
    let busy = false, page = 1;
    if (!body) return;
    const key = 'scroll:' + location.pathname + location.search;
    let restore = remember ? Number(sessionStorage.getItem(key)) || 0 : 0;
    if (remember) {
        sessionStorage.removeItem(key);
        window.addEventListener('pagehide', () => sessionStorage.setItem(key, String(body.scrollTop)));
        body.scrollTop = restore;
    }
    if (body.scrollTop >= restore) restore = 0;
    async function load() {
        if (busy || !more || !retry.hidden || (body.scrollTop >= restore && body.scrollHeight - body.scrollTop - body.clientHeight > 150)) return;
        busy = true;
        loading.hidden = false;
        try {
            const url = new URL(endpoint);
            url.search = new URLSearchParams({...params, page: page + 1});
            const response = await fetch(url, {headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error();
            const result = await response.json();
            const top = body.scrollTop;
            table.rows.add($(result.rows).filter('tr')).draw(false);
            body.scrollTop = Math.max(restore, top);
            if (body.scrollTop >= restore) restore = 0;
            more = result.more;
            page++;
        } catch {
            retry.hidden = false;
        } finally {
            busy = false;
            loading.hidden = true;
            if (more && retry.hidden) requestAnimationFrame(load);
        }
    }
    body?.addEventListener('scroll', load);
    retry.onclick = () => { retry.hidden = true; load(); };
    load();
}
</script>
