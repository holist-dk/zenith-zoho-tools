# Zenith Zoho Tools

Monorepo for WordPress plugins used on [zenithinnovations.net](https://zenithinnovations.net/).

```text
/
├── README.md
├── plugins/
│   └── zenith-zoho-tools/     ← active plugin (Calculator + Health Check)
├── shared/                    ← optional cross-plugin helpers (future)
└── .gitignore
```

## Plugins

| Plugin | Path | Shortcodes |
| --- | --- | --- |
| Zenith Zoho Tools | [`plugins/zenith-zoho-tools`](plugins/zenith-zoho-tools/) | `[zenith_zoho_calculator]` · `[zenith_zoho_health_check]` |

Install by copying **one plugin folder** into `wp-content/plugins/` — not the entire monorepo.

See [`plugins/zenith-zoho-tools/README.md`](plugins/zenith-zoho-tools/README.md) for install, Elementor placement, REST, scoring, and tests.

## Adding another tool

Prefer extending `zenith-zoho-tools` (shared styling, booking, REST, analytics) unless the feature must ship as a separate WP plugin.

Future tool ideas (same plugin): Automation Finder, Integration Finder, Migration Assessment.
