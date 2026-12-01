import { expect, test } from '@playwright/test';

async function login(page: any, email = 'owner.a@demo.squrtx.test', password = 'DemoPass123!', expected = /\/dashboard/) {
  await page.goto('/login');
  await page.locator('input[type=email]').fill(email);
  await page.locator('input[type=password]').fill(password);
  await page.getByRole('button', { name: /دخول/ }).click();
  await expect(page).toHaveURL(expected);
}

test('owner can log in, create a patient and open the chart', async ({ page }) => {
  await login(page);
  await page.getByRole('link', { name: 'المرضى', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'المرضى' })).toBeVisible();

  const stamp = Date.now();
  await page.getByRole('button', { name: 'مريض جديد' }).click();
  await page.getByLabel('الاسم الأول').fill('E2E');
  await page.getByLabel('اسم العائلة').fill(`Patient ${stamp}`);
  await page.getByLabel('الهاتف').fill(`+9677${String(stamp).slice(-8)}`);
  await page.getByRole('button', { name: 'حفظ المريض' }).click();

  await expect(page).toHaveURL(/\/patients\/[0-9a-f-]+/);
  await expect(page.getByText(`E2E Patient ${stamp}`).first()).toBeVisible();
  await expect(page.getByRole('heading', { name: 'مخطط الأسنان' })).toBeVisible();
});

test('owner can open appointments, commissions and security settings', async ({ page }) => {
  await login(page);

  await page.getByRole('link', { name: 'المواعيد', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'المواعيد' })).toBeVisible();
  await expect(page.getByText('قائمة الانتظار', { exact: false }).first()).toBeVisible();

  await page.getByRole('link', { name: 'عمولات الأطباء', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'عمولات الأطباء' })).toBeVisible();
  await expect(page.getByRole('button', { name: /قاعدة عمولة/ }).first()).toBeVisible();

  await page.getByRole('link', { name: 'إعدادات العيادة', exact: true }).click();
  await page.getByRole('button', { name: 'الأمان والجلسات' }).click();
  await expect(page.getByText('المصادقة الثنائية (TOTP)')).toBeVisible();
  await expect(page.getByText('الأجهزة والجلسات')).toBeVisible();
});

test('platform admin can open feature flags and announcements', async ({ page }) => {
  await login(page, 'platform@demo.squrtx.test', 'DemoPass123!', /\/platform/);
  await page.goto('/platform');
  await expect(page.getByRole('heading', { name: 'إدارة منصة SQURTX' })).toBeVisible();

  await page.getByRole('button', { name: 'الميزات' }).click();
  await expect(page.getByText('ميزات المنصة (Feature Flags)')).toBeVisible();

  await page.getByRole('button', { name: 'الإعلانات' }).click();
  await expect(page.getByText('الإعلانات العامة')).toBeVisible();
});

test('owner can chart a tooth, read its history and switch dentition', async ({ page }) => {
  await login(page);
  await page.getByRole('link', { name: 'المرضى', exact: true }).click();

  const stamp = Date.now();
  await page.getByRole('button', { name: 'مريض جديد' }).click();
  await page.getByLabel('الاسم الأول').fill('Chart');
  await page.getByLabel('اسم العائلة').fill(`Patient ${stamp}`);
  await page.getByLabel('الهاتف').fill(`+9677${String(stamp).slice(-8)}`);
  await page.getByRole('button', { name: 'حفظ المريض' }).click();
  await expect(page).toHaveURL(/\/patients\/[0-9a-f-]+/);

  await page.getByRole('button', { name: 'مخطط الأسنان' }).click();
  await page.getByRole('button', { name: 'عرض ثنائي الأبعاد' }).click();
  await page.locator('button[title^="16"]').first().click();
  await expect(page.getByText('السن المحدد')).toBeVisible();

  await page.getByRole('button', { name: 'تسوس' }).click();
  await page.locator('button:has-text("دهليزي")').first().click();
  await page.getByRole('button', { name: 'تسجيل الحالة' }).click();
  await expect(page.getByText('تم حفظ الحالة وربطها بالسجل')).toBeVisible();

  await page.getByRole('button', { name: 'التاريخ', exact: true }).click();
  await expect(page.getByText('تسوس').first()).toBeVisible();
  await expect(page.getByText('دهليزي').first()).toBeVisible();

  await page.getByRole('button', { name: 'الحالة الحالية' }).click();
  await page.getByRole('button', { name: 'أسنان لبنية' }).click();
  await expect(page.getByText('51', { exact: true }).first()).toBeVisible();
});

test('3D chart is the default and stays in sync with 2D', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  await page.getByRole('link', { name: 'المرضى', exact: true }).click();

  const stamp = Date.now();
  await page.getByRole('button', { name: 'مريض جديد' }).click();
  await page.getByLabel('الاسم الأول').fill('ThreeD');
  await page.getByLabel('اسم العائلة').fill(`Patient ${stamp}`);
  await page.getByLabel('الهاتف').fill(`+9677${String(stamp).slice(-8)}`);
  await page.getByRole('button', { name: 'حفظ المريض' }).click();
  await expect(page).toHaveURL(/\/patients\/[0-9a-f-]+/);

  await page.getByRole('button', { name: 'مخطط الأسنان' }).click();
  await expect(page.getByTestId('tooth-scene')).toBeVisible();

  const scene = await page.getByTestId('tooth-scene').boundingBox();
  if (!scene) throw new Error('3D scene has no bounding box');
  await page.waitForTimeout(4000);

  const selector = page.getByLabel('اختر سناً من المخطط');
  for (const [fx, fy] of [[0.38, 0.38], [0.38, 0.4], [0.4, 0.38], [0.36, 0.38]]) {
    await page.mouse.click(scene.x + scene.width * fx, scene.y + scene.height * fy);
    await page.waitForTimeout(400);
    if (await selector.inputValue()) break;
  }
  await expect(selector).not.toHaveValue('');

  await page.getByLabel('اختر سناً من المخطط').selectOption('16');

  const panel = page.getByTestId('tooth-detail-panel');
  await expect(panel).toBeVisible();
  await panel.getByRole('button', { name: 'تسوس' }).click();
  await panel.locator('button:has-text("دهليزي")').first().click();
  await panel.getByRole('button', { name: 'تسجيل الحالة' }).click();
  await expect(page.getByText('تم حفظ الحالة وربطها بالسجل')).toBeVisible();

  await page.getByRole('button', { name: 'عرض ثنائي الأبعاد' }).click();
  await expect(page.locator('button[title^="16"]').first()).toContainText('C');

  await page.getByRole('button', { name: 'عرض ثلاثي الأبعاد' }).click();
  await expect(page.getByTestId('tooth-scene')).toBeVisible();
  await expect(page.getByLabel('اختر سناً من المخطط')).toHaveValue('16');
  await expect(page.getByTestId('tooth-detail-panel')).toContainText('تسوس');

  await page.getByRole('button', { name: 'عزل الفك العلوي' }).click();
  await expect(page.getByRole('button', { name: 'عزل الفك العلوي' })).toHaveClass(/bg-white/);
  await page.getByRole('button', { name: 'الفكان معاً' }).click();

  await page.getByRole('button', { name: 'عرض ثنائي الأبعاد' }).click();
  await page.reload();
  await page.getByRole('button', { name: 'مخطط الأسنان' }).click();
  await expect(page.getByRole('button', { name: 'عرض ثنائي الأبعاد' })).toHaveClass(/bg-brand-700/);
  await expect(page.getByTestId('tooth-scene')).toHaveCount(0);

  await page.getByRole('button', { name: 'عرض ثلاثي الأبعاد' }).click();
  await page.reload();
  await page.getByRole('button', { name: 'مخطط الأسنان' }).click();
  await expect(page.getByTestId('tooth-scene')).toBeVisible();
});


test('falls back to 2D when WebGL is unavailable', async ({ page }) => {
  await page.addInitScript(() => {
    const original = HTMLCanvasElement.prototype.getContext;
    HTMLCanvasElement.prototype.getContext = function (type: string, ...args: any[]) {
      if (type === 'webgl' || type === 'webgl2' || type === 'experimental-webgl') return null;
      return (original as any).call(this, type, ...args);
    } as any;
  });

  await login(page);
  await page.getByRole('link', { name: 'المرضى', exact: true }).click();

  const stamp = Date.now();
  await page.getByRole('button', { name: 'مريض جديد' }).click();
  await page.getByLabel('الاسم الأول').fill('Fallback');
  await page.getByLabel('اسم العائلة').fill(`Patient ${stamp}`);
  await page.getByLabel('الهاتف').fill(`+9677${String(stamp).slice(-8)}`);
  await page.getByRole('button', { name: 'حفظ المريض' }).click();
  await expect(page).toHaveURL(/\/patients\/[0-9a-f-]+/);

  await page.getByRole('button', { name: 'مخطط الأسنان' }).click();
  await expect(page.getByText('جهازك لا يدعم WebGL')).toBeVisible();
  await expect(page.getByTestId('tooth-scene')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'عرض ثنائي الأبعاد' })).toHaveClass(/bg-brand-700/);
  await expect(page.locator('button[title^="11"]').first()).toBeVisible();
});
