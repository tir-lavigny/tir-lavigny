import { expect, test } from '@playwright/test';

test.describe('Navigation', () => {
    test.beforeEach(async ({ page }) => {
        await page.goto('/');
        await page.waitForLoadState('networkidle');
    });

    test('header contains main navigation links', async ({ page }) => {
        const nav = page.locator('nav').first();
        await expect(nav.getByRole('link', { name: 'Accueil' })).toBeVisible();
        await expect(nav.getByRole('link', { name: 'Événements' })).toBeVisible();
        await expect(nav.getByRole('button', { name: 'Tir', exact: true })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Devenir membre', exact: true })).toBeVisible();
    });

    test('shooting group opens a dropdown with its pages', async ({ page }) => {
        const nav = page.locator('nav').first();
        await nav.getByRole('button', { name: 'Tir', exact: true }).click();
        await expect(nav.getByRole('link', { name: 'Initiation au tir', exact: true })).toBeVisible();
        await expect(nav.getByRole('link', { name: 'Tirs militaires', exact: true })).toBeVisible();
        await expect(nav.getByRole('link', { name: 'Tir fédéral en campagne', exact: true })).toBeVisible();
    });

    test('nav link to events page works', async ({ page }) => {
        await page.locator('nav').first().getByRole('link', { name: 'Événements' }).click();
        await page.waitForLoadState('networkidle');
        await expect(page).toHaveURL(/\/events/);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    });

    test('dropdown link to shootings page works', async ({ page }) => {
        const nav = page.locator('nav').first();
        await nav.getByRole('button', { name: 'Tir', exact: true }).click();
        await nav.getByRole('link', { name: 'Tirs militaires', exact: true }).click();
        await page.waitForLoadState('networkidle');
        await expect(page).toHaveURL(/\/shootings/);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    });

    test('dropdown link to shootings field page works', async ({ page }) => {
        const nav = page.locator('nav').first();
        await nav.getByRole('button', { name: 'Tir', exact: true }).click();
        await nav.getByRole('link', { name: 'Tir fédéral en campagne', exact: true }).click();
        await page.waitForLoadState('networkidle');
        await expect(page).toHaveURL(/\/shootings\/field/);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    });

    test('menu link to honorary members page works', async ({ page }) => {
        await page.locator('nav').first().getByRole('link', { name: "Membres d'honneur", exact: true }).click();
        await page.waitForLoadState('networkidle');
        await expect(page).toHaveURL(/\/honorary-members/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText("Membres d'honneur");
    });

    test('logo links back to home', async ({ page }) => {
        await page.goto('/events');
        await page.waitForLoadState('networkidle');
        await page.getByTestId('site-logo').click();
        await page.waitForLoadState('networkidle');
        await expect(page).toHaveURL('/');
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    });
});

test.describe('Mobile navigation', () => {
    test.use({ viewport: { width: 390, height: 844 } });

    test('menu sheet lists top-level items and expands the shooting group', async ({ page }) => {
        await page.goto('/');
        await page.waitForLoadState('networkidle');

        await page.getByRole('button', { name: 'Ouvrir le menu' }).click();
        const sheet = page.getByRole('dialog');
        await expect(sheet.getByRole('link', { name: 'Accueil' })).toBeVisible();
        await expect(sheet.getByRole('link', { name: 'Événements' })).toBeVisible();

        await sheet.getByRole('button', { name: 'Tir' }).click();
        await expect(sheet.getByRole('link', { name: 'Tirs militaires' })).toBeVisible();
    });
});
