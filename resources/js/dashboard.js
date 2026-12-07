import {
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    LinearScale,
    Tooltip,
} from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

const LIST_FILTERS = ['areas', 'vsts_ids', 'resources', 'projects', 'statuses'];
const DEFAULT_STATUSES = ['Approved'];
const VISIBLE_OPTION_LIMIT = 200;

/**
 * Searchable multi-select; `selected` is bound to the parent with x-modelable.
 */
export function multiSelect(options) {
    const normalised = options.map((option) =>
        typeof option === 'object' ? { value: String(option.value), label: option.label } : { value: String(option), label: String(option) },
    );

    return {
        open: false,
        query: '',
        selected: [],
        options: normalised,

        matching() {
            const query = this.query.trim().toLowerCase();

            return query === '' ? this.options : this.options.filter((option) => option.label.toLowerCase().includes(query));
        },
        visibleOptions() {
            return this.matching().slice(0, VISIBLE_OPTION_LIMIT);
        },
        hiddenCount() {
            return Math.max(0, this.matching().length - VISIBLE_OPTION_LIMIT);
        },
        isSelected(value) {
            return this.selected.map(String).includes(value);
        },
        toggle(value) {
            this.selected = this.isSelected(value)
                ? this.selected.filter((item) => String(item) !== value)
                : [...this.selected, value];
        },
        summary(placeholder) {
            if (this.selected.length === 0) {
                return placeholder;
            }

            const labels = this.selected.map((value) => this.options.find((option) => option.value === String(value))?.label ?? value);

            return labels.length <= 2 ? labels.join(', ') : `${labels.length} selected`;
        },
    };
}

/**
 * Dashboard page: keeps filters in the URL, fetches /dashboard/data and renders cards, tables and charts.
 */
export function dashboard({ dataUrl, exportUrl, initial }) {
    const charts = {};
    let requestId = 0;

    return {
        filters: {
            areas: (initial.areas ?? []).map(String),
            vsts_ids: (initial.vsts_ids ?? []).map(String),
            resources: (initial.resources ?? []).map(String),
            projects: (initial.projects ?? []).map(String),
            statuses: initial.statuses?.length ? [...initial.statuses] : [...DEFAULT_STATUSES],
            date_from: initial.date_from ?? '',
            date_to: initial.date_to ?? '',
            search: initial.search ?? '',
        },
        sort: initial.sort ?? 'work_date',
        direction: initial.direction ?? 'desc',
        page: initial.page ?? 1,
        perPage: initial.per_page ?? 25,
        data: null,
        loading: false,
        error: null,

        init() {
            for (const key of [...LIST_FILTERS, 'date_from', 'date_to', 'search']) {
                this.$watch(`filters.${key}`, () => this.refresh(true));
            }

            this.$watch('perPage', () => this.refresh(true));
            this.refresh(false);
        },

        queryString() {
            const params = new URLSearchParams();

            for (const key of LIST_FILTERS) {
                this.filters[key].forEach((value) => params.append(`${key}[]`, value));
            }

            for (const key of ['date_from', 'date_to', 'search']) {
                if (this.filters[key]) {
                    params.set(key, this.filters[key]);
                }
            }

            params.set('sort', this.sort);
            params.set('direction', this.direction);
            params.set('page', this.page);
            params.set('per_page', this.perPage);

            return params.toString();
        },

        get exportHref() {
            return `${exportUrl}?${this.queryString()}`;
        },

        async refresh(resetPage) {
            if (resetPage) {
                this.page = 1;
            }

            const query = this.queryString();
            const id = ++requestId;
            window.history.replaceState(null, '', `${window.location.pathname}?${query}`);
            this.loading = true;
            this.error = null;

            try {
                const response = await fetch(`${dataUrl}?${query}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (id !== requestId) {
                    return;
                }

                if (!response.ok) {
                    const body = await response.json().catch(() => ({}));
                    this.error = body.message ?? `Could not load data (${response.status}).`;

                    return;
                }

                this.data = await response.json();
                this.$nextTick(() => this.renderCharts());
            } catch {
                if (id === requestId) {
                    this.error = 'Could not load data. Check your connection and try again.';
                }
            } finally {
                if (id === requestId) {
                    this.loading = false;
                }
            }
        },

        sortBy(column) {
            if (this.sort === column) {
                this.direction = this.direction === 'asc' ? 'desc' : 'asc';
            } else {
                this.sort = column;
                this.direction = column === 'work_date' || column === 'hours' ? 'desc' : 'asc';
            }

            this.refresh(true);
        },

        sortIndicator(column) {
            if (this.sort !== column) {
                return '';
            }

            return this.direction === 'asc' ? '▲' : '▼';
        },

        goToPage(page) {
            const last = this.data?.rows.meta.last_page ?? 1;
            this.page = Math.min(Math.max(1, page), last);
            this.refresh(false);
        },

        clearFilters() {
            this.filters.areas = [];
            this.filters.vsts_ids = [];
            this.filters.resources = [];
            this.filters.projects = [];
            this.filters.statuses = [...DEFAULT_STATUSES];
            this.filters.date_from = '';
            this.filters.date_to = '';
            this.filters.search = '';
        },

        get hasActiveFilters() {
            const f = this.filters;

            return f.areas.length || f.vsts_ids.length || f.resources.length || f.projects.length
                || f.date_from || f.date_to || f.search
                || f.statuses.length !== 1 || f.statuses[0] !== 'Approved';
        },

        get rangeLabel() {
            const meta = this.data?.rows.meta;

            if (!meta || meta.total === 0) {
                return '0 rows';
            }

            const from = (meta.current_page - 1) * meta.per_page + 1;
            const to = Math.min(meta.current_page * meta.per_page, meta.total);

            return `${from}–${to} of ${meta.total.toLocaleString()} rows`;
        },

        formatHours(value) {
            return Number(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        renderCharts() {
            this.renderChart('byArea', this.$refs.areaChart, this.data.charts.by_area);
            this.renderChart('byResource', this.$refs.resourceChart, this.data.charts.by_resource);
        },

        renderChart(key, canvas, rows) {
            if (!canvas) {
                return;
            }

            canvas.parentElement.style.height = `${Math.max(160, rows.length * 28 + 40)}px`;

            const dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            const textColor = dark ? '#d1d5db' : '#374151';
            const gridColor = dark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)';
            const labels = rows.map((row) => row.label);
            const values = rows.map((row) => Number(row.hours));

            if (charts[key]) {
                charts[key].data.labels = labels;
                charts[key].data.datasets[0].data = values;
                charts[key].update();

                return;
            }

            charts[key] = new Chart(canvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{ label: 'Hours', data: values, backgroundColor: '#6366f1', borderRadius: 3, maxBarThickness: 22 }],
                },
                options: {
                    indexAxis: 'y',
                    maintainAspectRatio: false,
                    animation: { duration: 200 },
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: (context) => ` ${this.formatHours(context.parsed.x)} h` } },
                    },
                    scales: {
                        x: { beginAtZero: true, ticks: { color: textColor }, grid: { color: gridColor } },
                        y: {
                            ticks: {
                                color: textColor,
                                callback(value) {
                                    const label = this.getLabelForValue(value);

                                    return label.length > 40 ? `${label.slice(0, 39)}…` : label;
                                },
                            },
                            grid: { display: false },
                        },
                    },
                },
            });
        },
    };
}
