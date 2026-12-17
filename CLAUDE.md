# CLAUDE.md — Spectre Icons

## Verified TODO Completion Workflow

For every TODO item Claude Code completes, use this sequence in the same change:

1. Keep the item in `TODO.md` while implementation or verification is in progress.
2. Confirm every acceptance criterion is met and the repository's required tests and validation gate pass.
3. Only after verification passes, remove the completed item from `TODO.md` immediately; do not leave it active or checked off.
4. Update `CHANGELOG.md` under `[Unreleased]` as usual, update the applicable `ROADMAP.md` shipped/status table and phase text, and update every other affected status or dependency reference.

If implementation is incomplete or any required check fails, keep the TODO item open and do not describe the work as shipped.

## Project Identity

**Plugin:** `spectre-icons`
**Human owner:** Bradley Potts (brad.potts@coastdigitalgroup.com)
**Primary AI developer:** Claude Code
**Plugin version:** 1.5.0
**Repo:** https://github.com/phcdevworks/spectre-icons

This file is the authoritative guide for Claude Code operating in this repository.
Read it before touching any source file.

## Multi-Agent Team

`AGENTS.md` is the shared guide for agent roles, edit boundaries, and PR
requirements. Claude Code is the lead implementation authority for feature
work, bug fixes, architecture, tests, and build reliability. Resolve conflicts
in this priority order: Bradley Potts -> `AGENTS.md` -> this file -> `CODEX.md`
and `.codex/*` checklists.

## What Claude Code Owns

- Feature implementation, bug fixes, and refactors
- Architecture decisions and structural improvements
- Code quality, PHP standards compliance, and test coverage
- Build reliability and CI troubleshooting
- Developer workflow and local tooling improvements
- Resolving implementation questions escalated from Codex or Antigravity

## Handoff

When a task crosses role boundaries, hand off rather than expanding scope.
See `AGENTS.md` for the full role and authority map.

Claude Code keeps implementation leadership. Pass completed implementation to
Codex for release-readiness review before Brad commits. See `CODEX.md` and
`.codex/release-readiness.md`.

## Git Access — Read-Only

**Claude Code has read-only git access in this repo, as part of a companywide
policy.** Claude Code must not run `git commit`, `git push`, `git tag`, or
any other git command that changes the repository, its refs, its configuration, or a remote — here. This supersedes the
prior commit/push/tag grant described in [AGENTS.md](AGENTS.md). OpenAI Codex
now executes all git operations for this repo; see [AGENTS.md](AGENTS.md)
and [CODEX.md](CODEX.md).

When work is ready, Claude Code runs all validation, then stops short of any mutating git command and hands off to Codex (or Bradley Potts) with a summary of files
changed and validation performed.

---

## What this plugin does

Spectre Icons registers curated SVG icon libraries (Lucide, Font Awesome Free)
inside Elementor's icon picker and renders them as inline SVGs on the frontend.
Libraries can be enabled or disabled per-install from Settings → Spectre Icons.

---

## Project layout

```
spectre-icons.php                  Plugin bootstrap + require list
includes/
  class-spectre-icons-svg-sanitizer.php     DOM-based SVG sanitizer
  core/
    class-spectre-icons-manifest-registry.php  Static icon registry (builder-agnostic)
    class-spectre-icons-icon-renderer.php       Inline SVG renderer (builder-agnostic)
    manifest-helpers.php                         Discovery, path resolution, header parsing
  elementor/
    class-spectre-icons-elementor-settings.php  Admin settings page + WP options
    class-spectre-icons-elementor-library-adapter.php  Passes libraries to Elementor filter
    icon-libraries.php                           Elementor-format library builder + filter hook
    integration-hooks.php                        WP hooks, enqueues, admin notices
assets/
  css/admin/spectre-icons-admin.css   Icon styles for editor + frontend
  js/elementor/spectre-icons-elementor.js  JS icon renderer for Elementor preview
  manifests/
    spectre-lucide.json       Lucide icon library (1545 icons)
    spectre-fontawesome.json  Font Awesome Free icon library
tests/
  phpunit/   Unit tests (no real WordPress required — bootstrap stubs WP functions)
  e2e/       Playwright end-to-end tests (requires running WP + Elementor)
```

---

## Architecture summary

**Registration flow (PHP)**

1. `plugins_loaded` → `spectre_icons_elementor_bootstrap()`
2. Bootstrap fires `Spectre_Icons_Elementor_Library_Adapter::instance($settings)`
3. Adapter applies `spectre_icons_elementor_icon_libraries` filter
4. `spectre_icons_elementor_register_manifest_libraries()` handles that filter:
   - calls `spectre_icons_get_library_definitions()` to discover manifests
   - resolves and hardens each manifest path
   - registers each library with `Spectre_Icons_Manifest_Registry`
   - returns Elementor-format config array
5. Adapter validates each library and exposes them to Elementor via
   `elementor/icons_manager/additional_tabs`

**Render flow (PHP — Elementor frontend/editor)**

`Spectre_Icons_Icon_Renderer::render_icon($icon_descriptor)` is the render
callback registered with Elementor. It:
1. Extracts library slug + icon slug from the descriptor
2. Fetches icon data from `Spectre_Icons_Manifest_Registry`
3. Sanitizes the SVG via `Spectre_Icons_SVG_Sanitizer`
4. Returns `<span class="prefix-slug style-class">SVG</span>`

**Render flow (JS — Elementor editor preview)**

The JS in `spectre-icons-elementor.js` runs in the Elementor editor iframe:
1. Reads `SpectreIconsElementorConfig.libraries` (localized via `wp_localize_script`)
2. Watches DOM via `MutationObserver` for elements matching each library's prefix selector
3. Fetches JSON manifests on demand and injects SVG via `innerHTML`
4. Handles tab hiding for disabled libraries

---

## Serialization-anchored slugs — NEVER CHANGE THESE

See `AGENTS.md` ("Serialization-anchored library slugs") for the authoritative
table of locked slugs, class prefixes, and manifest files. These values are
baked into every icon saved to the WordPress database. Changing them silently
breaks every existing page that uses Spectre Icons. They are locked in
`manifest-helpers.php` `$anchored` array. Display metadata (label, style,
label_icon) may be updated in the manifest JSON.

---

## Adding a new icon library

Drop a new `*.json` file into `assets/manifests/`. No PHP changes required for
non-bundled libraries. The JSON must have:

```json
{
  "name": "my-library",
  "label": "My Library",
  "style": "outline",
  "label_icon": "eicon-check",
  "class_prefix": "my-lib-",
  "icons": {
    "icon-slug": "<svg ...>...</svg>"
  }
}
```

The slug is derived from the filename (e.g. `my-library.json` → `my-library`).
The class prefix defaults to `{slug}-` if not specified in the manifest header.

For bundled libraries that must be serialization-safe, add them to `$anchored`
in `spectre_icons_get_library_definitions()` with explicit slug + prefix.

---

## Manifest JSON formats supported

The registry handles three manifest shapes:

1. **Top-level icon map** (preferred):
   `{ "icons": { "arrow-right": "<svg...>", ... } }`

2. **Icon map with body only**:
   `{ "icons": { "camera": { "body": "<path .../>" } } }`
   The registry wraps body content in a standard SVG shell.

3. **Indexed list**:
   `[ { "slug": "arrow-right", "svg": "<svg...>" }, ... ]`

---

## Development commands

```bash
# ── REQUIRED before every handoff to Brad ──────────────────────────────────
# PHPUnit + PHPCS alone are NOT sufficient. They cannot catch silent
# render_icon failures. Always run check:full before marking work done.
npm run test:e2e:setup   # start wp-env + install Elementor (once per session)
npm run check:full       # PHP tests + lint + smoke + elementor + my-icons E2E

# ── Individual commands ─────────────────────────────────────────────────────
# PHP only (no WP environment needed)
npm run check            # composer validate + composer test + composer lint
composer test            # PHPUnit only
bin/lint-php.sh          # PHPCS only
composer lint

# E2E tests (requires running wp-env — see .wp-env.json)
npm install
npm run test:e2e             # full E2E suite
npm run test:e2e:smoke       # activation + settings smoke test
npm run test:e2e:elementor   # icon picker + rendering flows (bundled libraries)
npm run test:e2e:my-icons    # My Icons upload + published frontend render

# wp-env lifecycle
npm run wp-env:start
npm run wp-env:install-elementor
npm run wp-env:stop
```

Environment variables for e2e tests:
- `SPECTRE_E2E_BASE_URL`
- `SPECTRE_E2E_ADMIN_USER`
- `SPECTRE_E2E_ADMIN_PASSWORD`

---

## Release preparation

Claude Code implements features and fixes with a `CHANGELOG.md [Unreleased]`
entry per change. Run `npm run check:full` (requires running wp-env) to
validate against the full CI suite — PHP tests, lint, and all three E2E
suites — before flagging work release-ready. `npm run check` alone is NOT
sufficient; it does not run E2E.

Cutting the release itself — version bump across all sync points, changelog
versioning, `v<version>` tag, and GitHub Release — is Codex's job; see
`CODEX.md` "Release Role" and `.codex/release-readiness.md` for the full
procedure. WordPress.org plugin submission stays with Bradley Potts.

---

## Key invariants

- `ver` for Elementor library config uses `filemtime($manifest_path)`, not the
  plugin version string — this avoids invalidating Elementor's cache on every
  release when the manifest hasn't changed.
- Elementor file cache is flushed once on the first admin load after a version
  bump (tracked via `spectre_icons_version` WP option in
  `spectre_icons_maybe_flush_elementor_cache`).
- SVG sanitizer uses DOM traversal with an explicit allowlist of tags and
  attributes — never bypass it for inline SVG output.
- Admin notices are scoped to the Plugins page and the plugin settings page only.
- `update_option( ..., false )` passes `$autoload = false` — icons options should
  not autoload.

---

## Memory files

Project memory is stored in:
`~/.claude/projects/-home-phcdevone-development-phcdev-plugins-spectre-icons/memory/`

Read `MEMORY.md` in that directory for ongoing project context across sessions.

---

## Constraints summary

See `AGENTS.md` for shared edit boundaries, locked slug rules, and SVG asset
restrictions. Claude Code-specific constraints:

- Do not add Elementor-specific logic outside the `includes/elementor/` directory
- Builder-agnostic core (`includes/core/`) must stay free of page-builder imports
- Do not rename or delete manifest files without a migration plan
