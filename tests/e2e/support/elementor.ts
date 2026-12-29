import { expect, type Locator, type Page } from '@playwright/test';
import { gotoAdmin } from './wp-admin';

export async function openNewPageInElementor(page: Page) {
  await gotoAdmin(page, 'index.php');

  const nonce = await page.evaluate(
    () => (window as unknown as { wpApiSettings?: { nonce?: string } }).wpApiSettings?.nonce ?? ''
  );

  const baseURL = process.env.SPECTRE_E2E_BASE_URL ?? 'http://localhost:8888';
  const response = await page.request.post(`${baseURL}/wp-json/wp/v2/pages`, {
    headers: { 'X-WP-Nonce': nonce },
    data: { title: `Elementor Test ${Date.now()}`, status: 'publish' },
  });

  if (!response.ok()) {
    throw new Error(`Could not create Elementor test page (HTTP ${response.status()}): ${await response.text()}`);
  }

  const data = await response.json() as { id: number };
  await page.goto(`/wp-admin/post.php?post=${data.id}&action=elementor`, { waitUntil: 'domcontentloaded' });
  await waitForEditorReady(page);
  await expect(page.getByPlaceholder('Search Widget...')).toBeVisible({ timeout: 60_000 });
}

export async function addIconWidget(page: Page) {
  await waitForEditorReady(page);
  const widgetSearch = page.getByPlaceholder('Search Widget...');
  await widgetSearch.fill('icon');
  await dismissEditorOverlays(page);
  await page.getByText('Icon', { exact: true }).click();
}

export async function addWidget(page: Page, label: string) {
  await waitForEditorReady(page);
  const widgetSearch = page.getByPlaceholder('Search Widget...');
  await widgetSearch.fill(label);
  await dismissEditorOverlays(page);
  await page.getByText(label, { exact: true }).first().click();
}

export async function expandFirstRepeaterItem(page: Page) {
  const toggle = page
    .getByRole('complementary')
    .first()
    .getByRole('button', { name: /List Item #1|Facebook/i })
    .first();
  await expect(toggle).toBeVisible();
  await toggle.click();
}

export async function openIconPicker(page: Page) {
  const trigger = page
    .getByRole('button', { name: /Icon Library/i })
    .or(page.locator('[data-setting="selected_icon"]').locator('..'))
    .or(page.getByText('Icon Library', { exact: true }))
    .first();

  await expect(trigger).toBeVisible();
  await trigger.click();
  await expect(getIconManagerModal(page)).toBeVisible();
}

export async function dismissEditorOverlays(page: Page) {
  const selectors = [
    page.getByRole('button', { name: /^Close$/i }),
    page.getByRole('button', { name: /^close$/i }),
    page.getByRole('button', { name: /^Skip$/i }),
    page.getByRole('button', { name: /^Got it$/i }),
    page.getByRole('button', { name: /^Done$/i }),
    page.locator('[aria-label="Close"]').first(),
    page.locator('.elementor-guide-button-skip').first(),
    page.locator('.e-notice__dismiss').first(),
    page.locator('#e-announcements-root button').filter({ hasText: /^close$/i }).first(),
    page.locator('#e-announcements-root [aria-label="Close"]').first(),
  ];

  for (const locator of selectors) {
    if (await locator.count().catch(() => 0)) {
      const first = locator.first();
      if (await first.isVisible().catch(() => false)) {
        await first.click().catch(() => {});
      }
    }
  }
}

async function waitForEditorReady(page: Page) {
  await page.locator('#elementor-loading').waitFor({ state: 'hidden', timeout: 60_000 }).catch(() => {});
  await dismissEditorOverlays(page);
  const overlay = page.locator('.announcements-screen-overlay');
  const cleared = await overlay.waitFor({ state: 'hidden', timeout: 30_000 }).then(() => true).catch(() => false);
  if (!cleared) {
    await page.evaluate(() => {
      document.querySelectorAll('.announcements-screen-overlay, #e-announcements-root').forEach(el => (el as HTMLElement).style.display = 'none');
    });
  }
}

export async function ensureLibraryTabVisible(page: Page, librarySlug: string) {
  const tab = getLibraryTab(page, librarySlug);
  await expect(tab).toBeVisible();
  await tab.click();
}

export async function selectLibraryByLabel(page: Page, label: string) {
  const modal = getIconManagerModal(page);
  const tab = modal.getByText(label, { exact: true }).first();

  await expect(tab).toBeVisible();
  await tab.click();
}

export function getIconManagerModal(page: Page): Locator {
  return page.locator('#elementor-icons-manager-modal');
}

export function getLibraryTab(page: Page, libraryName: string): Locator {
  const modal = getIconManagerModal(page);

  return modal
    .locator(
      [
        `[data-library="${libraryName}"]`,
        `[data-tab="${libraryName}"]`,
        `[data-icon-library="${libraryName}"]`,
        `[data-name="${libraryName}"]`,
        `[data-value="${libraryName}"]`,
        `[href*="${libraryName}"]`,
        `[aria-controls*="${libraryName}"]`,
        `[id*="${libraryName}"]`,
      ].join(', ')
    )
    .first();
}

export async function selectFirstRenderedSpectreIcon(page: Page) {
  const modal = getIconManagerModal(page);
  const iconCandidate = modal
    .locator('.spectre-icon-item, .spectre-icon--rendered, [class*="spectre-lucide-"], [class*="spectre-fa-"], [class*="spectre-phosphor-"]')
    .first();

  await expect(iconCandidate).toBeVisible();
  await iconCandidate.click();

  const insertButton = modal.getByRole('button', { name: /^Insert$/i }).first();
  await expect(insertButton).toBeVisible();
  await insertButton.click();
  await expect(modal).toBeHidden();
}

export function getEditorPreviewIcon(page: Page): Locator {
  return page
    .frameLocator('iframe')
    .locator('[data-widget_type="icon.default"], .elementor-widget-icon')
    .first();
}

export async function getEditorPostUrl(page: Page): Promise<string> {
  const url = new URL(page.url());
  const postId = url.searchParams.get('post') || url.searchParams.get('p');
  if (!postId) throw new Error(`Could not extract post ID from editor URL: ${page.url()}`);
  return `/?p=${postId}`;
}

export async function publishElementorPage(page: Page) {
  const publishButton = page
    .locator(
      [
        '#elementor-panel-saver-button-publish',
        '.elementor-panel-footer-saver-publish button',
        'button:has-text("Publish")',
        'button:has-text("Update")',
      ].join(', ')
    )
    .first();

  await expect(publishButton).toBeVisible();
  await publishButton.click();

  const viewPageLink = page
    .getByRole('link', { name: /view page|have a look/i })
    .or(page.getByRole('button', { name: /view page|have a look/i }))
    .first();

  const publishedLinkVisible = await viewPageLink
    .waitFor({ state: 'visible', timeout: 30_000 })
    .then(() => true)
    .catch(() => false);

  if (!publishedLinkVisible) {
    await expect(publishButton).toBeDisabled();
  }
}

export async function openPublishedPage(page: Page) {
  const viewPageLink = page
    .getByRole('link', { name: /view page|have a look/i })
    .or(page.getByRole('button', { name: /view page|have a look/i }))
    .first();

  await expect(viewPageLink).toBeVisible();

  if (await viewPageLink.evaluate((element) => element.tagName.toLowerCase() === 'a')) {
    const href = await viewPageLink.getAttribute('href');

    if (!href) {
      throw new Error('Published page link did not expose an href.');
    }

    await page.goto(href, { waitUntil: 'domcontentloaded' });
    return;
  }

  await viewPageLink.click();
  await page.waitForLoadState('domcontentloaded');
}
