{{-- Stock screens in the back office. Filament's own colour variables, so light/dark just work. --}}
<style>
    .ro-stock-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .ro-stock-table th { text-align: left; font-weight: 600; color: var(--gray-500); padding: .5rem .5rem; border-bottom: 1px solid var(--gray-200); white-space: nowrap; }
    .ro-stock-table td { padding: .5rem .5rem; border-bottom: 1px solid var(--gray-100); vertical-align: top; }
    .dark .ro-stock-table th { border-color: var(--gray-700); color: var(--gray-400); }
    .dark .ro-stock-table td { border-color: var(--gray-800); }
    .ro-stock-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .ro-stock-muted { color: var(--gray-500); font-size: .8125rem; }
    .ro-stock-plus { color: var(--success-600); }
    .ro-stock-minus { color: var(--danger-600); }
    .ro-stock-scroll { overflow-x: auto; }
    .ro-stock-chips { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: 1rem; }
    .ro-stock-chip { border-radius: .75rem; padding: .5rem .75rem; font-size: .8125rem; box-shadow: inset 0 0 0 1px var(--gray-200); }
    .dark .ro-stock-chip { box-shadow: inset 0 0 0 1px var(--gray-700); }
    .ro-tabs { display: flex; gap: .25rem; padding: .25rem; border-radius: .75rem; background: var(--gray-100); margin-bottom: 1rem; width: fit-content; max-width: 100%; overflow-x: auto; }
    .dark .ro-tabs { background: var(--gray-800); }
    .ro-tab { border-radius: .5rem; padding: .375rem .875rem; font-size: .875rem; font-weight: 600; color: var(--gray-600); display: flex; align-items: center; gap: .5rem; white-space: nowrap; }
    .dark .ro-tab { color: var(--gray-300); }
    .ro-tab[aria-selected="true"] { background: white; color: var(--gray-950); box-shadow: 0 1px 2px rgb(0 0 0 / .08); }
    .dark .ro-tab[aria-selected="true"] { background: var(--gray-700); color: white; }
    .ro-count { border-radius: 999px; padding: 0 .5rem; font-size: .75rem; line-height: 1.25rem; }
    .ro-count--high { background: var(--danger-100); color: var(--danger-700); }
    .ro-count--medium { background: var(--warning-100); color: var(--warning-700); }
    .ro-count--low { background: var(--info-100, var(--primary-100)); color: var(--info-700, var(--primary-700)); }
    .dark .ro-count--high { background: var(--danger-950); color: var(--danger-300); }
    .dark .ro-count--medium { background: var(--warning-950); color: var(--warning-300); }
    .dark .ro-count--low { background: var(--info-950, var(--primary-950)); color: var(--info-300, var(--primary-300)); }
    .ro-alert { display: flex; gap: .75rem; align-items: flex-start; padding: .625rem 0; border-bottom: 1px solid var(--gray-100); }
    .dark .ro-alert { border-color: var(--gray-800); }
    .ro-alert:last-child { border-bottom: 0; }
    .ro-dot { width: .625rem; height: .625rem; border-radius: 999px; margin-top: .375rem; flex: none; }
    .ro-dot--high { background: var(--danger-500); } .ro-dot--medium { background: var(--warning-500); } .ro-dot--low { background: var(--info-500, var(--primary-500)); }
    .ro-alert strong { font-weight: 600; }
    .ro-empty { padding: 1.5rem 0; text-align: center; color: var(--gray-500); font-size: .875rem; }
    .ro-bar { height: .375rem; border-radius: 999px; background: var(--gray-100); overflow: hidden; margin-top: .25rem; }
    .dark .ro-bar { background: var(--gray-800); }
    .ro-bar > span { display: block; height: 100%; background: var(--primary-500); border-radius: 999px; }
</style>
