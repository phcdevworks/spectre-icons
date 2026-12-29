// Builds assets/manifests/spectre-phosphor.json from the pinned
// @phosphor-icons/core package (regular style).
//
//   npm run build:phosphor      write the manifest
//   npm run validate:phosphor   fail if the manifest is stale
//
// The build only adds icons. Sites save icon names in their content, so an
// icon that has shipped keeps its name and drawing even if Phosphor later
// changes or removes it.

import { existsSync, readFileSync, readdirSync, writeFileSync } from 'node:fs'
import { basename, join } from 'node:path'

const repoRoot = join(import.meta.dirname, '..')
const packageRoot = join(repoRoot, 'node_modules', '@phosphor-icons', 'core')
const sourceDir = join(packageRoot, 'assets', 'regular')
const manifestPath = join(repoRoot, 'assets', 'manifests', 'spectre-phosphor.json')

const current = existsSync(manifestPath) ? readFileSync(manifestPath, 'utf8') : ''
const shipped: Record<string, string> = current
  ? (JSON.parse(current) as { icons: Record<string, string> }).icons
  : {}

const icons: Record<string, string> = { ...shipped }
for (const file of readdirSync(sourceDir)) {
  const slug = basename(file, '.svg')
  if (!/^[a-z0-9-]+$/.test(slug)) {
    throw new Error(`Unexpected icon file name: ${file}`)
  }
  icons[slug] ??= readFileSync(join(sourceDir, file), 'utf8').trim()
}

const { version } = JSON.parse(readFileSync(join(packageRoot, 'package.json'), 'utf8')) as {
  version: string
}
const slugs = Object.keys(icons).sort()

// The plugin reads the fields before "icons" without decoding the icons, and
// looks up single icons by the exact `"slug": "<svg` layout of this output.
const output = `${JSON.stringify(
  {
    name: 'phosphor',
    label: 'Phosphor',
    style: 'filled',
    label_icon: 'eicon-favorite',
    enabled_by_default: false,
    source: `@phosphor-icons/core ${version}, regular style`,
    license: 'MIT, Copyright (c) 2023 Phosphor Icons. See assets/licenses/phosphor-LICENSE.txt',
    icon_count: slugs.length,
    icons: Object.fromEntries(slugs.map((slug) => [slug, icons[slug]]))
  },
  null,
  2
)}\n`

if (process.argv.includes('--check')) {
  if (output !== current) {
    console.error('assets/manifests/spectre-phosphor.json is stale. Run `npm run build:phosphor`.')
    process.exit(1)
  }
  console.log(`Phosphor manifest valid: ${slugs.length} icons.`)
} else {
  writeFileSync(manifestPath, output, 'utf8')
  console.log(`Wrote ${slugs.length} Phosphor icons.`)
}
