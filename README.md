# Spectre Icons

Spectre Icons is PHCDevworks' WordPress icon-management product. It brings
bundled and custom SVG libraries into WordPress workflows while serving as the
public entry point to the wider Spectre ecosystem.

The plugin adds bundled and uploaded SVG icon libraries to the WordPress block
editor (Gutenberg) and to Elementor's icon picker, with per-library
enable/disable controls. Elementor is optional. Icons render as inline SVG so
they inherit theme colors through builder color controls, and uploaded icons
are sanitized and stored in a site-specific My Icons library.

Maintained by [PHCDevworks](https://go.phcdev.co). It ships bundled SVG icon
libraries (Lucide, Font Awesome Free, and Phosphor) and per-library enable/disable
controls for the block editor and Elementor today, with the architecture built to
support additional page builders as they're added.

## Repository Snapshot

| Field | Value |
|-------|-------|
| Project team | `project-plugins` |
| Repository role | WordPress and Elementor icon-library plugin |
| Package/artifact | `spectre-icons` |
| Current version/status | 1.5.0 |

## Standard Workflow

1. Read [AGENTS.md](AGENTS.md), then the agent-specific guide for the task.
2. Check [TODO.md](TODO.md) and [ROADMAP.md](ROADMAP.md) for current scope.
3. Make the smallest repo-local change that satisfies the task.
4. Run `npm run check` when validation is required or practical.
5. Update docs and [CHANGELOG.md](CHANGELOG.md) only when behavior, public
   contracts, or release-relevant metadata changed.

## Documentation Map

| Guide | Path |
|-------|------|
| Agent rules | [AGENTS.md](AGENTS.md) |
| Claude Code | [CLAUDE.md](CLAUDE.md) |
| Codex | [CODEX.md](CODEX.md) |
| Copilot | [COPILOT.md](COPILOT.md) |
| Antigravity | [ANTIGRAVITY.md](ANTIGRAVITY.md) |
| Grok  | [GROK.md](GROK.md)   |
| Roadmap | [ROADMAP.md](ROADMAP.md) |
| Todo | [TODO.md](TODO.md) |
| Changelog | [CHANGELOG.md](CHANGELOG.md) |
| Security | [SECURITY.md](SECURITY.md) |

[![CI](https://github.com/phcdevworks/spectre-icons/actions/workflows/tests.yml/badge.svg)](https://github.com/phcdevworks/spectre-icons/actions/workflows/tests.yml)
[![GitHub issues](https://img.shields.io/github/issues/phcdevworks/spectre-icons)](https://github.com/phcdevworks/spectre-icons/issues)
[![GitHub pulls](https://img.shields.io/github/issues-pr/phcdevworks/spectre-icons)](https://github.com/phcdevworks/spectre-icons/pulls)
[![License](https://img.shields.io/github/license/phcdevworks/spectre-icons)](LICENSE)

Spectre Icons adds Lucide, Font Awesome Free, Phosphor, and your own uploaded SVG icons to
the WordPress block editor (Gutenberg) and Elementor as inline SVG. Elementor is
optional. Libraries can be enabled or disabled
individually from plugin settings. Disabled libraries are hidden from the picker
— icons already placed on your site keep rendering.

[Contributing](CONTRIBUTING.md) | [Changelog](CHANGELOG.md) |
[Security Policy](SECURITY.md) |
[WordPress Plugin Directory](https://wordpress.org/plugins/spectre-icons/)

## When To Use This Plugin

**Use Spectre Icons if:**

- You are building WordPress sites with the block editor or Elementor and want
  Lucide, Font Awesome Free, or Phosphor in an icon picker.
- You want icons to render as inline SVG so they inherit theme colors through
  the editor's color controls without a separate font file.
- You want to enable or disable icon libraries individually without touching
  icons already placed on your site.
- You want a site-specific `My Icons` library for sanitized SVG uploads.

**Do not use Spectre Icons if:**

- You need an icon picker in a builder other than Elementor or the WordPress
  block editor, though the `[spectre-icon]` shortcode works anywhere.
- You need custom icon fonts, CSS-class icon libraries, sprite-based rendering,
  or bulk third-party icon-pack management.

## Features

- Spectre Icon block for the WordPress block editor, with a searchable picker
- Elementor icon picker integration
- `[spectre-icon]` shortcode for content, widgets, and theme templates
- Manifest-driven icon library registration — no scattered builder-specific definitions
- Inline SVG rendering in both editor preview and frontend
- Enable or disable individual icon libraries from plugin settings
- Upload custom SVG files to a site-specific `My Icons` library
- Disabled libraries are hidden from the picker; existing icons keep rendering
- Theme-friendly color inheritance through builder color controls
- Modular architecture for future builder support

## Installation

### WordPress admin

1. Go to `Plugins -> Add New`
2. Search for `Spectre Icons`
3. Click `Install Now`, then activate
4. Open `Settings -> Spectre Icons`

### Manual

1. Download the plugin ZIP
2. Go to `Plugins -> Add New -> Upload Plugin`
3. Upload, activate, then open `Settings -> Spectre Icons`

### From source

```bash
git clone https://github.com/phcdevworks/spectre-icons.git
cd spectre-icons
composer install
bin/lint-php.sh
```

## Usage

Go to `Settings -> Spectre Icons` and enable the libraries you want. Use
`Settings -> My Icons` to upload site-specific SVG icons. Then add icons in the
block editor, in Elementor, or with a shortcode.

### Elementor

Open any Elementor widget that has an icon field and choose a Spectre Icons tab from the
picker.

Supported widgets include Icon, Icon Box, Icon List, and Social Icons.

### Block editor

Add the **Spectre Icon** block, select **Choose icon**, and search by name. Size,
link, and accessible label are in the block sidebar, along with color and
spacing. It does not need Elementor.

### Shortcode

`[spectre-icon]` renders any bundled or uploaded icon as inline SVG in content,
widgets, or theme templates. It does not need Elementor.

```text
[spectre-icon name="github" size="20"]
[spectre-icon name="house" library="fontawesome" label="Home"]
```

| Attribute | Purpose |
|-----------|---------|
| `name` | Icon name. Required; an unknown name renders nothing. |
| `size` | Width and height in pixels. Default `24`. |
| `library` | `lucide`, `fontawesome`, `user` (My Icons), or `phosphor`. Without it, Lucide, Font Awesome, and My Icons are searched in that order; Phosphor must be named. |
| `label` | Accessible name. Without it the icon is decorative and hidden from screen readers. |

The icon takes the surrounding text color. Font Awesome names work with or
without their style prefix (`whatsapp` or `brands-whatsapp`).

## Included Icon Libraries

- Lucide Icons
- Font Awesome Free
- Phosphor (regular style), off until you enable it
- My Icons, a site-specific library for uploaded SVG files

The bundled SVG files are locked source assets. Registration, rendering, and admin controls can evolve but the bundled icon files themselves are not modified as part of normal development.

## Requirements

- WordPress 6.0+, tested up to 7.2
- PHP 7.4+
- Elementor is optional: 3.x / 4.x for its icon picker, tested through
  Elementor 4.x

## Development

### Local setup

```bash
git clone https://github.com/phcdevworks/spectre-icons.git
cd spectre-icons
composer install   # installs PHPUnit and PHPCS
npm install        # installs Playwright and wp-env
```

### Full validation (mirrors CI)

```bash
npm run check       # composer validate + composer test + composer lint
npm run check:full  # PHP checks + Playwright smoke, block, Elementor, and My Icons e2e
```

### Individual commands

```bash
bin/lint-php.sh          # PHP lint (PHPCS)
composer lint            # PHP lint via Composer script
composer test            # PHPUnit — no WordPress environment required
```

### E2E tests (requires a running WordPress + Elementor environment)

```bash
npm run test:e2e:setup      # start wp-env, install pinned Elementor, activate Spectre Icons
npm run test:e2e            # full Playwright suite
npm run test:e2e:smoke      # activation and settings check
npm run test:e2e:block      # Spectre Icon block in the WordPress editor
npm run test:e2e:elementor  # icon picker and rendering flows
npm run test:e2e:my-icons   # uploaded icon picker, editor preview, and frontend flows
npm run wp-env:stop         # stop the local environment
```

Optional environment variables for remote WP targets:

- `SPECTRE_E2E_BASE_URL`
- `SPECTRE_E2E_ADMIN_USER`
- `SPECTRE_E2E_ADMIN_PASSWORD`

## Troubleshooting

**Icons don't appear in the Elementor picker after installation**
Go to Settings → Spectre Icons and confirm the library is enabled. Then go to
Elementor → Tools → Regenerate Files & Data to flush the editor cache.

**Blank icon previews in the Elementor editor after a plugin update**
The plugin flushes its editor cache on the first admin load after an update. If
blank icons persist, go to Elementor → Tools → Regenerate Files & Data.

**PHPUnit fails with class-not-found errors**
Run `composer install` to install dev dependencies before running tests.

**`npm run check` fails on `composer validate`**
Run `composer install` to bring `composer.lock` in sync before validating.

## AI And Automation Boundaries

Claude Code is the primary development agent for this
repository. Codex handles releases, including version sync across all sync
points, cutting tagged releases, and GitHub Releases. GitHub Copilot provides
development support.

Git authority varies by agent: Claude Code is read-only, while authorized
agents commit and push directly to `main`; tagging and release authority stay
scoped by role. WordPress.org plugin submission remains Bradley Potts's sole
authority. See [AGENTS.md](AGENTS.md) for the full commit-policy and
release-authority grant.

**Protected from automated change:** serialization-anchored library slugs,
class prefixes, and manifest files (see `AGENTS.md`), and the bundled SVG
icon assets, which are locked source files. See [AGENTS.md](AGENTS.md) for
full agent governance and boundary rules.

## Contributing

Keep contributions focused on icon-library expansion for builders. Treat bundled SVG files as locked assets. See [CONTRIBUTING.md](CONTRIBUTING.md) for the full workflow.

## License

Plugin code is `GPL-2.0-or-later`. See [LICENSE](LICENSE).

Bundled icon libraries retain their upstream licenses:

- Lucide — ISC
- Font Awesome Free — icons CC BY 4.0, code MIT
- Phosphor — MIT
