'use strict';

/**
 * Entry point aplikasi desktop (Electron).
 *
 * - Menjalankan server PHP bawaan (runtime PHP statis yang ikut dipaketkan)
 *   hanya di 127.0.0.1 pada port acak.
 * - Membuka UI di jendela aplikasi.
 * - Database SQLite disimpan di folder data aplikasi (userData), bukan di
 *   folder instalasi, supaya tetap ada setelah update dan tidak butuh akses admin.
 * - Koneksi ke ONT/router berjalan dari komputer ini (LAN atau WiFi) karena
 *   PHP hanya melakukan koneksi TCP keluar ke IP router.
 */

const { app, BrowserWindow, shell, dialog } = require('electron');
const { spawn } = require('node:child_process');
const path = require('node:path');
const fs = require('node:fs');
const http = require('node:http');
const net = require('node:net');

let phpProc = null;
let mainWindow = null;
let serverUrl = '';
let quitting = false;

function freePort() {
  return new Promise((resolve, reject) => {
    const srv = net.createServer();
    srv.unref();
    srv.on('error', reject);
    srv.listen(0, '127.0.0.1', () => {
      const { port } = srv.address();
      srv.close(() => resolve(port));
    });
  });
}

function phpExeName() {
  return process.platform === 'win32' ? 'php.exe' : 'php';
}

function resolvePhp() {
  const exe = phpExeName();
  const candidates = [];
  if (app.isPackaged) candidates.push(path.join(process.resourcesPath, 'php', exe));
  candidates.push(path.join(__dirname, 'php-runtime', exe));
  for (const c of candidates) {
    if (fs.existsSync(c)) return { bin: c, bundled: true };
  }
  return { bin: exe, bundled: false }; // fallback: PHP dari PATH (mode pengembangan)
}

function appDir() {
  // Dev: folder root project. Terpaket: resources/app.
  return path.join(__dirname, '..');
}

function dataDir() {
  const dir = path.join(app.getPath('userData'), 'data');
  fs.mkdirSync(dir, { recursive: true });
  return dir;
}

function startPhp(port) {
  const php = resolvePhp();
  const docRoot = path.join(appDir(), 'public');
  const env = { ...process.env, ONT_MODE_DATA_DIR: dataDir() };

  phpProc = spawn(php.bin, ['-S', `127.0.0.1:${port}`, '-t', docRoot], {
    cwd: appDir(),
    env,
    stdio: ['ignore', 'pipe', 'pipe'],
    windowsHide: true,
  });
  phpProc.stdout.on('data', (d) => process.stdout.write(d));
  phpProc.stderr.on('data', (d) => process.stderr.write(d));
  phpProc.on('exit', () => {
    phpProc = null;
  });
  phpProc.on('error', (err) => {
    console.error('Gagal menjalankan PHP:', err.message);
  });

  return php;
}

function waitForServer(url, timeoutMs) {
  const deadline = Date.now() + timeoutMs;
  return new Promise((resolve, reject) => {
    const retry = () => {
      if (Date.now() > deadline) {
        reject(new Error('Server lokal tidak merespons dalam batas waktu.'));
        return;
      }
      setTimeout(tryOnce, 200);
    };
    const tryOnce = () => {
      const req = http.get(url + '/login.php', (res) => {
        res.resume();
        if (res.statusCode && res.statusCode < 500) resolve();
        else retry();
      });
      req.on('error', retry);
      req.setTimeout(1000, () => req.destroy());
    };
    tryOnce();
  });
}

function stopPhp() {
  if (phpProc) {
    try { phpProc.kill(); } catch (_) { /* ignore */ }
    phpProc = null;
  }
}

async function boot() {
  let port;
  serverUrl = '';
  try {
    port = await freePort();
    serverUrl = `http://127.0.0.1:${port}`;
    const php = startPhp(port);
    await waitForServer(serverUrl, 15000);
    if (!php.bundled) console.log('Memakai PHP sistem (PATH):', php.bin);
  } catch (err) {
    dialog.showErrorBox(
      'ONT Mode Changer',
      'Gagal menjalankan server lokal.\n\n' + (err && err.message ? err.message : String(err)) +
      '\n\nInstal ulang aplikasi, atau pastikan PHP tersedia di PATH untuk mode pengembangan.'
    );
    quitting = true;
    app.quit();
    return;
  }

  mainWindow = new BrowserWindow({
    width: 1360,
    height: 860,
    minWidth: 980,
    minHeight: 640,
    title: 'ONT Mode Changer',
    autoHideMenuBar: true,
    backgroundColor: '#f4f6fa',
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
    },
  });

  mainWindow.loadURL(serverUrl + '/');
  mainWindow.webContents.setWindowOpenHandler(({ url }) => {
    if (/^https?:/i.test(url)) shell.openExternal(url);
    return { action: 'deny' };
  });
  mainWindow.on('closed', () => {
    mainWindow = null;
  });
}

const gotLock = app.requestSingleInstanceLock();
if (!gotLock) {
  app.quit();
} else {
  app.on('second-instance', () => {
    if (mainWindow) {
      if (mainWindow.isMinimized()) mainWindow.restore();
      mainWindow.focus();
    }
  });

  app.whenReady().then(boot);

  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0 && serverUrl) {
      mainWindow = new BrowserWindow({
        width: 1360, height: 860, minWidth: 980, minHeight: 640,
        title: 'ONT Mode Changer', autoHideMenuBar: true, backgroundColor: '#f4f6fa',
        webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: true },
      });
      mainWindow.loadURL(serverUrl + '/');
      mainWindow.on('closed', () => { mainWindow = null; });
    }
  });

  app.on('window-all-closed', () => {
    quitting = true;
    app.quit();
  });

  app.on('before-quit', () => {
    quitting = true;
    stopPhp();
  });

  process.on('exit', stopPhp);
}
