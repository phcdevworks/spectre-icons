import { test, expect } from '@playwright/test';
import {
  addIconWidget,
  getEditorPostUrl,
  getEditorPreviewIcon,
  getIconManagerModal,
  openIconPicker,
  openNewPageInElementor,
  publishElementorPage,
  selectFirstRenderedSpectreIcon,
  selectLibraryByLabel,
} from '../support/elementor';
import { openSpectreIconsSettings, saveSettings, setLibraryEnabled } from '../support/wp-admin';

test.describe('Phosphor library', () => {
  test.afterEach(async ({ page }) => {
    await openSpectreIconsSettings(page);
    await setLibraryEnabled(page, 'Phosphor', false);
    await saveSettings(page);
  });

  test('is hidden from the Elementor picker until it is enabled', async ({ page }) => {
    await openSpectreIconsSettings(page);
    await expect(page.getByLabel('Phosphor')).not.toBeChecked();
    await setLibraryEnabled(page, 'Lucide Icons', true);
    await saveSettings(page);

    await openNewPageInElementor(page);
    await addIconWidget(page);
    await openIconPicker(page);

    const modal = getIconManagerModal(page);
    await expect(modal.getByText('Lucide Icons', { exact: true })).toBeVisible();
    await expect(modal.getByText('Phosphor', { exact: true })).toBeHidden();
  });

  test('renders in the editor and on the published page once enabled', async ({ page }) => {
    await openSpectreIconsSettings(page);
    await setLibraryEnabled(page, 'Phosphor', true);
    await saveSettings(page);

    await openNewPageInElementor(page);
    await addIconWidget(page);
    await openIconPicker(page);
    await selectLibraryByLabel(page, 'Phosphor');
    await selectFirstRenderedSpectreIcon(page);
    await expect(getEditorPreviewIcon(page)).toBeVisible();

    await publishElementorPage(page);
    await page.goto(await getEditorPostUrl(page), { waitUntil: 'domcontentloaded' });

    const icon = page.locator('.elementor-icon [class*="spectre-phosphor-"] svg').first();
    await expect(icon).toBeVisible();
    await expect(icon).toHaveAttribute('viewBox', '0 0 256 256');
  });
});
