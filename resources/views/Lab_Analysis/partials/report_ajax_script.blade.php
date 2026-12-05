<script>
    (function () {
        const containerSelector = @json($containerSelector);
        const tableSelector = @json($tableSelector);
        const formSelector = @json($formSelector);
        const endpointUrl = @json($endpointUrl);
        const kpiMap = @json($kpiMap ?? []);

        function updateStatsUi(data) {
            if (!data) return;
            const totalBadge = document.getElementById('recordsTotalBadge');
            if (totalBadge && typeof data.total !== 'undefined') {
                totalBadge.textContent = `${data.total} records`;
            }
            if (data.stats) {
                Object.entries(kpiMap).forEach(([elId, statKey]) => {
                    const el = document.getElementById(elId);
                    if (el && typeof data.stats[statKey] !== 'undefined') {
                        el.textContent = data.stats[statKey];
                    }
                });
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            if (typeof window.initAjaxTable === 'function') {
                window.labReportAjaxTable = window.initAjaxTable({
                    container: containerSelector,
                    table: tableSelector,
                    form: formSelector,
                    endpoint: endpointUrl,
                    debounce: 250,
                    onAfterUpdate: function (_container, responseData) {
                        updateStatsUi(responseData);
                    }
                });
            }
        });

        window.resetLabReportFilters = function (event) {
            const form = document.querySelector(formSelector);
            if (form) {
                const searchEl = form.querySelector('input[name="search"]');
                const fromEl = form.querySelector('input[name="from"]');
                const toEl = form.querySelector('input[name="to"]');
                if (searchEl) searchEl.value = '';
                if (fromEl) fromEl.value = '';
                if (toEl) toEl.value = '';
            }
            if (window.labReportAjaxTable) {
                if (event) event.preventDefault();
                window.labReportAjaxTable.applyFilters({
                    search: null,
                    from: null,
                    to: null
                });
            }
        };
    })();
</script>

