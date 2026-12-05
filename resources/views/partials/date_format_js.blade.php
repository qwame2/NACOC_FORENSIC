@once
<script>
window.nacocFormatDateDmy = function (val, fallback = 'N/A') {
    if (val === null || val === undefined) return fallback;
    const raw = String(val).trim();
    if (!raw || /^(N\/A|NA|NULL|UNSPECIFIED|-|\u2014|\u2013)$/i.test(raw)) return fallback;

    if (/^\d{2}-\d{2}-\d{4}(?:\s.*)?$/.test(raw)) return raw;

    const isoMatch = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T\s](.+))?$/);
    if (isoMatch) {
        const dmy = `${isoMatch[3]}-${isoMatch[2]}-${isoMatch[1]}`;
        if (isoMatch[4]) {
            const cleanTime = isoMatch[4].replace(/Z$/i, '').replace(/\.\d+$/, '');
            return `${dmy} ${cleanTime}`;
        }
        return dmy;
    }

    const parsed = new Date(raw);
    if (!isNaN(parsed.getTime())) {
        const dd = String(parsed.getDate()).padStart(2, '0');
        const mm = String(parsed.getMonth() + 1).padStart(2, '0');
        return `${dd}-${mm}-${parsed.getFullYear()}`;
    }
    return raw;
};

window.nacocTodayDmy = function () {
    const now = new Date();
    const dd = String(now.getDate()).padStart(2, '0');
    const mm = String(now.getMonth() + 1).padStart(2, '0');
    return `${dd}-${mm}-${now.getFullYear()}`;
};

window.nacocStartClockDmy = function (options = {}) {
    const elemId = options.elemId || 'liveClock';
    const useUtc = Boolean(options.utc);
    const separator = options.separator ?? ' ';
    const suffix = options.suffix ?? ' UTC';
    const render = function () {
        const now = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        const dd = pad(useUtc ? now.getUTCDate() : now.getDate());
        const mm = pad((useUtc ? now.getUTCMonth() : now.getMonth()) + 1);
        const yyyy = useUtc ? now.getUTCFullYear() : now.getFullYear();
        const hh = pad(useUtc ? now.getUTCHours() : now.getHours());
        const mi = pad(useUtc ? now.getUTCMinutes() : now.getMinutes());
        const ss = pad(useUtc ? now.getUTCSeconds() : now.getSeconds());
        const el = document.getElementById(elemId);
        if (el) {
            el.textContent = `${dd}-${mm}-${yyyy}${separator}${hh}:${mi}:${ss}${suffix}`;
        }
    };
    render();
    setInterval(render, 1000);
};
</script>
@endonce
