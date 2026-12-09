# Shared library

Optional code shared by more than one Zenith Zoho WordPress plugin.

## When to put something here

- A helper, constant set, or small utility is needed by **2+ plugins**
- Duplicating it would create drift (e.g. shared booking URL defaults, analytics helpers)

## When not to

- Logic used by only one plugin → keep it inside that plugin
- Third-party Composer packages → prefer per-plugin `vendor/` until the monorepo adopts a shared Composer root

## Suggested layout (as the repo grows)

```text
shared/
├── README.md          ← this file
├── php/
│   └── class-zenith-booking.php
└── js/
    └── analytics.js
```

## Loading shared PHP from a plugin

WordPress only loads files inside the activated plugin directory. Options:

1. **Dev symlink / copy on deploy** — copy needed `shared/php/*` into the plugin’s `includes/shared/` when packaging.
2. **Explicit require with known path** — only if both the monorepo and WordPress install share a filesystem layout (local/dev only).

Until a second plugin exists, leave this folder empty aside from this README.
