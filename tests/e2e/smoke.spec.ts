import { test, expect } from '@playwright/test';
import { expectPluginActive, gotoAdmin, openSpectreIconsSettings } from './support/wp-admin';

test.describe('WordPress admin smoke', () => {
  test('Spectre Icons is active and exposes its settings screen', async ({ page }) => {
    await expectPluginActive(page, 'Spectre Icons');
    await openSpectreIconsSettings(page);

    await expect(page.getByLabel('Lucide Icons')).toBeVisible();
    await expect(page.getByLabel('Font Awesome')).toBeVisible();
  });

  test('the [spectre-icon] shortcode renders on a published page', async ({ page }) => {
    await gotoAdmin(page, 'index.php');

    const nonce = await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text();
    const response = await page.request.post('/index.php?rest_route=/wp/v2/pages', {
      headers: { 'X-WP-Nonce': nonce },
      data: {
        title: 'Spectre Icon shortcode',
        status: 'publish',
        content:
          '<!-- wp:html --><div id="spectre-shortcode">[spectre-icon name="github" size="20"][spectre-icon name="whatsapp" size="32" label="WhatsApp"][spectre-icon name="no-such-icon"]</div><!-- /wp:html -->',
      },
    });
    expect(response.ok()).toBeTruthy();

    const { link } = (await response.json()) as { link: string };
    await page.goto(link, { waitUntil: 'domcontentloaded' });

    const icons = page.locator('#spectre-shortcode svg');
    await expect(icons).toHaveCount(2);
    await expect(icons.first()).toHaveAttribute('aria-hidden', 'true');
    expect((await icons.first().boundingBox())?.width).toBe(20);
    await expect(page.getByRole('img', { name: 'WhatsApp' })).toBeVisible();
    await expect(page.locator('#spectre-shortcode')).toHaveText('');
  });
});
