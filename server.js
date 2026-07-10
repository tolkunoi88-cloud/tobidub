import express from 'express';
import path from 'path';
import { fileURLToPath } from 'url';
import apiApp from './api/index.js';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const app = express();
const PORT = 3000; // Hardcoded to 3000 as per environment constraints

// 1. Mount API Router
app.use(apiApp);

// 2. Custom routing to match vercel.json dynamic anime rewrites
app.get('/anime/:slug', (req, res) => {
  res.sendFile(path.join(__dirname, 'anime', 'index.html'));
});
app.get('/anime/:slug/index.html', (req, res) => {
  res.sendFile(path.join(__dirname, 'anime', 'index.html'));
});

// Admin panel fallback
app.get('/admin', (req, res) => {
  res.sendFile(path.join(__dirname, 'admin', 'admin.html'));
});

// 3. Serve all other static files from root
app.use(express.static(__dirname));

// 4. Final fallback to index.html for SPA-like routes
app.get('*', (req, res) => {
  if (req.url.startsWith('/api/')) {
    return res.status(404).json({ success: false, error: 'Endpoint topilmadi' });
  }
  res.sendFile(path.join(__dirname, 'index.html'));
});

app.listen(PORT, () => {
  console.log(`TobiDub server running on http://localhost:${PORT}`);
});
