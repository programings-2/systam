import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './e2e',
  timeout: 45_000,
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://127.0.0.1:8000',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    locale: 'ar-YE',
  },
  projects: [{
    name: 'chromium',
    use: {
      ...devices['Desktop Chrome'],
      launchOptions: { executablePath: '/usr/bin/chromium', args: ['--no-sandbox'] },
    },
  }],
  webServer: {
    command: 'php ../backend/artisan serve --host=127.0.0.1 --port=8000',
    url: 'http://127.0.0.1:8000/api/v1/health',
    reuseExistingServer: true,
    timeout: 60_000,
  },
});
