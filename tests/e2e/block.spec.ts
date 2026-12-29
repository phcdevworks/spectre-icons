import { test, expect, type Page } from '@playwright/test';
import { gotoAdmin } from './support/wp-admin';

interface EditorBlock {
  clientId: string;
  attributes: Record<string, unknown>;
}

/** The parts of WordPress's `wp.data` registry these tests use. */
interface EditorWindow {
  wp?: {
    data: {
      select(store: string): {
        getBlockCount(): number;
        getBlocks(): EditorBlock[];
        isFeatureActive?(feature: string): boolean;
      };
      dispatch(store: string): {
        set(scope: string, name: string, value: unknown): void;
        toggleFeature(feature: string): void;
        updateBlockAttributes(clientId: string, attributes: Record<string, unknown>): void;
        savePost(): Promise<void>;
        selectBlock(clientId: string): void;
        openGeneralSidebar(name: string): void;
      };
    };
  };
}

/** Create a draft page and open it in the block editor with welcome guides off. */
async function openEditor(page: Page, content: string): Promise<{ id: number; link: string }> {
  await gotoAdmin(page, 'index.php');

  const nonce = await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text();
  const response = await page.request.post('/index.php?rest_route=/wp/v2/pages', {
    headers: { 'X-WP-Nonce': nonce },
    data: { title: 'Spectre Icon block', status: 'publish', content },
  });
  expect(response.ok()).toBeTruthy();
  const { id, link } = (await response.json()) as { id: number; link: string };

  await page.goto(`/wp-admin/post.php?post=${id}&action=edit`, { waitUntil: 'domcontentloaded' });
  await page.waitForFunction(() => {
    const data = (window as unknown as EditorWindow).wp?.data;
    return Boolean(data?.select('core/block-editor')?.getBlockCount());
  });
  await page.evaluate(() => {
    const { dispatch, select } = (window as unknown as Required<EditorWindow>).wp.data;
    for (const scope of ['core/edit-post', 'core']) {
      dispatch('core/preferences').set(scope, 'welcomeGuide', false);
    }
    if (select('core/edit-post').isFeatureActive?.('welcomeGuide')) {
      dispatch('core/edit-post').toggleFeature('welcomeGuide');
    }
  });

  return { id, link };
}

/** The editor canvas is an iframe or part of the page, depending on WordPress and its plugins. */
async function canvas(page: Page) {
  const block = '[data-type="spectre-icons/icon"]';
  await expect
    .poll(async () => (await page.locator(block).count()) + (await page.frameLocator('iframe[name="editor-canvas"]').locator(block).count()))
    .toBeGreaterThan(0);
  return (await page.locator(block).count())
    ? page.locator(block).first()
    : page.frameLocator('iframe[name="editor-canvas"]').locator(block).first();
}

test.describe('Spectre Icon block', () => {
  test('search, choose, save, reload, and view an icon', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));

    const { link } = await openEditor(page, '<!-- wp:spectre-icons/icon /-->');

    let block = await canvas(page);
    await block.getByRole('button', { name: 'Choose icon' }).click();

    const dialog = page.getByRole('dialog', { name: 'Choose an icon' });
    await expect(dialog.getByRole('button', { name: 'Load more' })).toBeVisible();

    await dialog.getByLabel('Search icons').fill('whatsapp');
    await expect(dialog.getByRole('status')).toHaveText('3 icons');
    await dialog.getByLabel('Search icons').fill('house');
    const house = dialog.getByRole('button', { name: 'house, Lucide Icons', exact: true });
    await expect(house.locator('svg')).toBeVisible();
    await house.click();
    await expect(dialog).toBeHidden();
    await expect(block.locator('svg')).toBeVisible();

    // Settings and saving go through the same store the sidebar uses.
    await page.evaluate(async () => {
      const { select, dispatch } = (window as unknown as Required<EditorWindow>).wp.data;
      const saved = select('core/block-editor').getBlocks()[0]!;
      dispatch('core/block-editor').updateBlockAttributes(saved.clientId, {
        size: 64,
        url: 'https://example.org/',
        label: 'Go home',
        textAlign: 'center',
        style: { color: { text: '#ff0000' } },
      });
      await dispatch('core/editor').savePost();
    });

    await page.reload({ waitUntil: 'domcontentloaded' });
    block = await canvas(page);
    await expect(block.locator('svg')).toBeVisible();
    expect((await block.locator('svg').boundingBox())?.width).toBe(64);

    await page.goto(link, { waitUntil: 'domcontentloaded' });
    const homeLink = page.getByRole('link', { name: 'Go home' });
    await expect(homeLink).toHaveAttribute('href', 'https://example.org/');
    const icon = homeLink.locator('svg');
    await expect(icon).toBeVisible();
    expect((await icon.boundingBox())?.width).toBe(64);
    await expect(icon).toHaveCSS('color', 'rgb(255, 0, 0)');

    const [iconBox, wrapperBox] = [
      await icon.boundingBox(),
      await page.locator('.wp-block-spectre-icons-icon').boundingBox(),
    ];
    const center = (box: typeof iconBox) => (box?.x ?? 0) + (box?.width ?? 0) / 2;
    expect(Math.abs(center(iconBox) - center(wrapperBox))).toBeLessThan(2);

    expect(errors).toEqual([]);
  });

  test('sidebar controls update the block', async ({ page }) => {
    await openEditor(page, '<!-- wp:spectre-icons/icon {"library":"spectre-lucide","icon":"star"} /-->');
    const block = await canvas(page);
    await expect(block.locator('svg')).toBeVisible();

    await page.evaluate(() => {
      const { select, dispatch } = (window as unknown as Required<EditorWindow>).wp.data;
      dispatch('core/block-editor').selectBlock(select('core/block-editor').getBlocks()[0]!.clientId);
      dispatch('core/edit-post').openGeneralSidebar('edit-post/block');
    });

    await page.getByRole('spinbutton', { name: 'Size in pixels' }).fill('96');
    await expect.poll(async () => (await block.locator('svg').boundingBox())?.width).toBe(96);
    await expect(page.getByLabel('Open in new tab')).toHaveCount(0);
    await page.getByLabel('Link', { exact: true }).fill('https://example.org/');
    await page.getByLabel('Open in new tab').check();

    const attributes = await page.evaluate(
      () => (window as unknown as Required<EditorWindow>).wp.data.select('core/block-editor').getBlocks()[0]!.attributes
    );
    expect(attributes).toMatchObject({ size: 96, url: 'https://example.org/', opensInNewTab: true });
  });

  test('a missing icon offers a replacement and shows visitors nothing', async ({ page }) => {
    const { link } = await openEditor(
      page,
      '<!-- wp:spectre-icons/icon {"library":"spectre-lucide","icon":"no-such-icon"} /-->'
    );
    const block = await canvas(page);
    await expect(block.getByText(/"no-such-icon" could not be loaded/)).toBeVisible();
    await expect(block.getByRole('button', { name: 'Choose icon' })).toBeVisible();

    await page.goto(link, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.wp-block-spectre-icons-icon')).toHaveCount(0);
  });

  test('the icon search requires a signed-in editor', async ({ request }) => {
    const response = await request.get('/index.php?rest_route=/spectre-icons/v1/icons');
    expect(response.status()).toBe(401);
  });
});
