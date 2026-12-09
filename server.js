require('dotenv').config();
const express = require('express');
const cors = require('cors');
const helmet = require('helmet');
const compression = require('compression');
const rateLimit = require('express-rate-limit');
const { createClient } = require('@supabase/supabase-js');
const { Pool } = require('pg');

const app = express();
const PORT = process.env.PORT || 3000;

// ============================================================
// Supabase client (PostgreSQL backend)
// ============================================================
const supabase = createClient(
  process.env.SUPABASE_URL,
  process.env.SUPABASE_ANON_KEY
);

// PostgreSQL pool (fallback / direct queries if needed)
const pool = new Pool({
  connectionString: process.env.DATABASE_URL,
  max: 10,
  idleTimeoutMillis: 30000,
  connectionTimeoutMillis: 2000,
});

// ============================================================
// Middleware (optimasi agar smooth / tidak lag)
// ============================================================
app.use(helmet({
  crossOriginEmbedderPolicy: false,
  contentSecurityPolicy: false,
}));
app.use(compression()); // gzip response = lebih cepat
app.use(cors());
app.use(express.json({ limit: '2mb' }));
app.use(express.urlencoded({ extended: true, limit: '2mb' }));

// Rate limit agar tidak kena brute-force / spam
app.use(rateLimit({
  windowMs: 60 * 1000,
  max: 100,
  message: { error: 'Terlalu banyak request, coba lagi nanti' },
}));

// Health check
app.get('/api/health', async (req, res) => {
  try {
    await pool.query('SELECT 1');
    res.json({ status: 'ok', database: 'connected', timestamp: new Date().toISOString() });
  } catch (e) {
    res.json({ status: 'ok', database: 'disconnected', timestamp: new Date().toISOString() });
  }
});

// ============================================================
// Contoh route: ambil jadwal sholat (dari Supabase / DB)
// ============================================================
app.get('/api/jadwal-sholat', async (req, res) => {
  try {
    const { data, error } = await supabase
      .from('prayer_cache')
      .select('*')
      .limit(1);
    if (error) throw error;
    res.json({ success: true, data });
  } catch (e) {
    res.status(500).json({ success: false, error: e.message });
  }
});

// ============================================================
// Contoh route: donasi
// ============================================================
app.get('/api/donasi', async (req, res) => {
  try {
    const { data, error } = await supabase
      .from('donations')
      .select('*')
      .order('created_at', { ascending: false })
      .limit(20);
    if (error) throw error;
    res.json({ success: true, data });
  } catch (e) {
    res.status(500).json({ success: false, error: e.message });
  }
});

// ============================================================
// Root route (halaman utama)
// ============================================================
app.get('/', (req, res) => {
  res.send(`
    <!DOCTYPE html>
    <html lang="id">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>Aplikasi Masjid Nusantara</title>
      <style>
        body{font-family:system-ui,sans-serif;background:#f6f2e7;color:#152b24;display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;margin:0}
        .box{background:#fff;padding:40px;border-radius:20px;box-shadow:0 20px 60px rgba(7,59,45,.12);max-width:600px;text-align:center}
        h1{color:#0b5d46;margin-bottom:16px}
        p{line-height:1.6;color:#374151}
        a{color:#0b5d46;text-decoration:none;font-weight:600}
        a:hover{text-decoration:underline}
        .api{margin-top:24px;font-size:.9rem;color:#6b7a73}
        code{background:#f1f5f2;padding:2px 6px;border-radius:6px}
      </style>
    </head>
    <body>
      <div class="box">
        <h1>🕌 Aplikasi Masjid Nusantara</h1>
        <p>Backend API berjalan di Vercel + Supabase.</p>
        <div class="api">
          <p>Endpoint tersedia:</p>
          <p><code>GET /api/health</code> — Cek status server</p>
          <p><code>GET /api/jadwal-sholat</code> — Jadwal sholat</p>
          <p><code>GET /api/donasi</code> — Data donasi</p>
          <p><br><a href="/api/health">Cek Health →</a></p>
        </div>
      </div>
    </body>
    </html>
  `);
});

// ============================================================
// Static assets (untuk frontend lokal, kalau perlu)
// ============================================================
app.use('/assets', express.static('assets'));

// 404 handler
app.use((req, res) => {
  res.status(404).json({ success: false, error: 'Route tidak ditemukan' });
});

// Error handler
app.use((err, req, res, next) => {
  console.error(err);
  res.status(500).json({ success: false, error: 'Internal server error' });
});

// Only listen when running locally (not on Vercel serverless)
if (process.env.VERCEL !== '1') {
  app.listen(PORT, () => {
    console.log(`Server berjalan di http://localhost:${PORT}`);
  });
}

module.exports = app;
