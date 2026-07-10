import express from 'express';
import cors from 'cors';
import bcrypt from 'bcryptjs';
import jwt from 'jsonwebtoken';
import { fileURLToPath } from 'url';
import path from 'path';
import fs from 'fs';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const dbPath = path.join(__dirname, 'database.json');

const app = express();
app.use(cors());
app.use(express.json());

// Load database helper
function readDB() {
  try {
    const data = fs.readFileSync(dbPath, 'utf8');
    return JSON.parse(data);
  } catch (err) {
    return { anime: [], episodes: [], categories: [], settings: {} };
  }
}

function writeDB(data) {
  try {
    fs.writeFileSync(dbPath, JSON.stringify(data, null, 2), 'utf8');
    return true;
  } catch (err) {
    console.error("Database write error:", err);
    return false;
  }
}

// Admin configuration
const ADMIN_EMAIL = 'tobi@dub.uz';
const ADMIN_PASS_HASH = '$2y$10$8K1p/a0dL1LXMIgoEDFrOOemMxrGJEFuCPdwGHlMxDK0mDz2vK1K.';
const JWT_SECRET = process.env.JWT_SECRET || 'tobidub_secret_key_2024_super_secret';
const TOKEN_EXPIRY = '24h';

// Authentication middleware
function verifyToken(req, res, next) {
  const authHeader = req.headers['authorization'];
  const token = authHeader && authHeader.split(' ')[1];
  if (!token) {
    return res.status(401).json({ success: false, error: 'Avtorizatsiya talab qilingan' });
  }
  jwt.verify(token, JWT_SECRET, (err, decoded) => {
    if (err) {
      return res.status(401).json({ success: false, error: 'Avtorizatsiya muddati o\'tgan yoki noto\'g\'ri' });
    }
    req.userEmail = decoded.email;
    next();
  });
}

// Create Express Router to support both with and without '/api' prefix
const apiRouter = express.Router();

// ----- AUTH -----
apiRouter.post('/auth/login', (req, res) => {
  const { email, password } = req.body;
  if (!email || !password) {
    return res.status(400).json({ success: false, error: 'Email va parol kiritilishi shart' });
  }

  // Support environment variable or hash check
  const checkPass = process.env.ADMIN_PASSWORD || 'admin123';
  let isMatch = false;

  if (email === ADMIN_EMAIL) {
    if (password === checkPass) {
      isMatch = true;
    } else {
      // Safely check original PHP bcrypt hash
      try {
        const jsHash = ADMIN_PASS_HASH.replace(/^\$2y\$/, '$2a$');
        isMatch = bcrypt.compareSync(password, jsHash);
      } catch (e) {
        console.error("Hash comparison failed:", e);
      }
    }
  }

  if (isMatch) {
    const token = jwt.sign({ email }, JWT_SECRET, { expiresIn: TOKEN_EXPIRY });
    return res.json({ success: true, token, email });
  }
  return res.status(401).json({ success: false, error: 'Login yoki parol xato' });
});

// ----- ANIME -----
apiRouter.get('/anime', (req, res) => {
  const db = readDB();
  let list = [...(db.anime || [])];

  // Map each anime with its episode list for high-speed client-side rendering
  list = list.map(a => {
    const eps = (db.episodes || []).filter(e => e.animeId === a.id);
    eps.sort((x, y) => x.number - y.number);
    return { ...a, episodeList: eps };
  });

  const { search, status, sort } = req.query;
  if (search) {
    const q = String(search).toLowerCase();
    list = list.filter(a => 
      (a.name || '').toLowerCase().includes(q) || 
      (a.genres && a.genres.some(g => g.toLowerCase().includes(q)))
    );
  }
  if (status) {
    list = list.filter(a => String(a.status).toLowerCase() === String(status).toLowerCase());
  }
  if (sort) {
    if (sort === 'rating') list.sort((x, y) => (y.rating || 0) - (x.rating || 0));
    else if (sort === 'year') list.sort((x, y) => (y.year || 0) - (x.year || 0));
    else if (sort === 'name') list.sort((x, y) => (x.name || '').localeCompare(y.name || ''));
  }
  res.json({ success: true, data: list, total: list.length });
});

apiRouter.get('/anime/:idOrSlug', (req, res) => {
  const db = readDB();
  const param = req.params.idOrSlug;
  const anime = (db.anime || []).find(a => a.slug === param || String(a.id) === param);
  if (!anime) {
    return res.status(404).json({ success: false, error: 'Anime topilmadi' });
  }
  const eps = (db.episodes || []).filter(e => e.animeId === anime.id);
  eps.sort((x, y) => x.number - y.number);
  const animeWithEps = { ...anime, episodeList: eps };
  res.json({ success: true, data: animeWithEps });
});

apiRouter.post('/anime', verifyToken, (req, res) => {
  const db = readDB();
  const input = req.body;
  if (!input || !input.name) {
    return res.status(400).json({ success: false, error: 'Nomi kiritilishi shart' });
  }
  const newId = db.anime && db.anime.length > 0 ? Math.max(...db.anime.map(a => a.id)) + 1 : 1;
  const newAnime = {
    id: newId,
    slug: input.slug || input.name.toLowerCase().replace(/[^a-z0-9]+/g, '-'),
    name: input.name,
    poster: input.poster || '',
    banner: input.banner || '',
    rating: parseFloat(input.rating) || 0,
    genres: Array.isArray(input.genres) ? input.genres : (input.genres ? String(input.genres).split(',').map(s=>s.trim()) : []),
    year: parseInt(input.year) || new Date().getFullYear(),
    status: input.status || 'Airing',
    studio: input.studio || '',
    dubber: input.dubber || 'TobiDub',
    duration: input.duration || '',
    synopsis: input.synopsis || '',
    seoTitle: input.seoTitle || '',
    seoDescription: input.seoDescription || ''
  };
  if (!db.anime) db.anime = [];
  db.anime.push(newAnime);
  writeDB(db);
  res.status(201).json({ success: true, data: newAnime, message: 'Anime qo\'shildi' });
});

apiRouter.put('/anime/:idOrSlug', verifyToken, (req, res) => {
  const db = readDB();
  const param = req.params.idOrSlug;
  const idx = (db.anime || []).findIndex(a => a.slug === param || String(a.id) === param);
  if (idx === -1) {
    return res.status(404).json({ success: false, error: 'Anime topilmadi' });
  }
  db.anime[idx] = { ...db.anime[idx], ...req.body };
  writeDB(db);
  res.json({ success: true, message: 'Anime yangilandi' });
});

apiRouter.delete('/anime/:idOrSlug', verifyToken, (req, res) => {
  const db = readDB();
  const param = req.params.idOrSlug;
  const idx = (db.anime || []).findIndex(a => a.slug === param || String(a.id) === param);
  if (idx === -1) {
    return res.status(404).json({ success: false, error: 'Anime topilmadi' });
  }
  const removedId = db.anime[idx].id;
  db.anime.splice(idx, 1);
  db.episodes = (db.episodes || []).filter(e => e.animeId !== removedId);
  writeDB(db);
  res.json({ success: true, message: 'Anime o\'chirildi' });
});

// ----- EPISODES -----
apiRouter.get('/episodes', (req, res) => {
  const db = readDB();
  let list = [...(db.episodes || [])];
  const { animeId } = req.query;
  if (animeId) {
    list = list.filter(e => String(e.animeId) === String(animeId));
  }
  list.sort((x, y) => x.number - y.number);
  res.json({ success: true, data: list, total: list.length });
});

apiRouter.get('/episodes/:id', (req, res) => {
  const db = readDB();
  const ep = (db.episodes || []).find(e => String(e.id) === req.params.id);
  if (!ep) {
    return res.status(404).json({ success: false, error: 'Epizod topilmadi' });
  }
  res.json({ success: true, data: ep });
});

apiRouter.post('/episodes', verifyToken, (req, res) => {
  const db = readDB();
  const input = req.body;
  if (!input || !input.animeId || !input.number) {
    return res.status(400).json({ success: false, error: 'Anime ID va epizod raqami shart' });
  }
  const newId = db.episodes && db.episodes.length > 0 ? Math.max(...db.episodes.map(e => e.id)) + 1 : 1;
  const ep = {
    id: newId,
    animeId: parseInt(input.animeId),
    number: parseInt(input.number),
    title: input.title || (input.number + '-qism'),
    url: input.url || '',
    player: input.player || 'TobiDub Player',
    quality: input.quality || '1080p'
  };
  if (!db.episodes) db.episodes = [];
  db.episodes.push(ep);
  writeDB(db);
  res.status(201).json({ success: true, data: ep, message: 'Epizod qo\'shildi' });
});

apiRouter.put('/episodes/:id', verifyToken, (req, res) => {
  const db = readDB();
  const idx = (db.episodes || []).findIndex(e => String(e.id) === req.params.id);
  if (idx === -1) {
    return res.status(404).json({ success: false, error: 'Epizod topilmadi' });
  }
  db.episodes[idx] = { ...db.episodes[idx], ...req.body };
  writeDB(db);
  res.json({ success: true, message: 'Epizod yangilandi' });
});

apiRouter.delete('/episodes/:id', verifyToken, (req, res) => {
  const db = readDB();
  const idx = (db.episodes || []).findIndex(e => String(e.id) === req.params.id);
  if (idx === -1) {
    return res.status(404).json({ success: false, error: 'Epizod topilmadi' });
  }
  db.episodes.splice(idx, 1);
  writeDB(db);
  res.json({ success: true, message: 'Epizod o\'chirildi' });
});

// ----- CATEGORIES -----
apiRouter.get('/categories', (req, res) => {
  const db = readDB();
  res.json({ success: true, data: db.categories || [] });
});

apiRouter.post('/categories', verifyToken, (req, res) => {
  const db = readDB();
  const { name } = req.body;
  if (!name) {
    return res.status(400).json({ success: false, error: 'Nom kiritilishi shart' });
  }
  if (!db.categories) db.categories = [];
  if (db.categories.includes(name)) {
    return res.status(409).json({ success: false, error: 'Mavjud' });
  }
  db.categories.push(name);
  db.categories.sort();
  writeDB(db);
  res.status(201).json({ success: true, data: db.categories, message: 'Qo\'shildi' });
});

apiRouter.delete('/categories/:name', verifyToken, (req, res) => {
  const db = readDB();
  if (db.categories) {
    db.categories = db.categories.filter(c => c !== req.params.name);
    writeDB(db);
  }
  res.json({ success: true, data: db.categories || [], message: 'O\'chirildi' });
});

// ----- SETTINGS -----
apiRouter.get('/settings', (req, res) => {
  const db = readDB();
  res.json({ success: true, data: db.settings || {} });
});

apiRouter.put('/settings', verifyToken, (req, res) => {
  const db = readDB();
  db.settings = { ...(db.settings || {}), ...req.body };
  writeDB(db);
  res.json({ success: true, data: db.settings, message: 'Yangilandi' });
});

// ----- SEARCH -----
apiRouter.get('/search', (req, res) => {
  const db = readDB();
  const q = (req.query.q || '').toLowerCase();
  if (q.length < 1) {
    return res.status(400).json({ success: false, error: 'Qidiruv so\'zi kerak' });
  }
  const results = (db.anime || []).filter(a => 
    (a.name || '').toLowerCase().includes(q) || 
    (a.genres && a.genres.some(g => g.toLowerCase().includes(q)))
  );
  res.json({ success: true, data: results, total: results.length });
});

// ----- STATS -----
apiRouter.get('/stats', (req, res) => {
  const db = readDB();
  res.json({
    success: true,
    data: {
      totalAnime: (db.anime || []).length,
      totalEpisodes: (db.episodes || []).length,
      airing: (db.anime || []).filter(a => a.status === 'Airing').length,
      completed: (db.anime || []).filter(a => a.status === 'Completed').length,
      categories: db.categories ? db.categories.length : 0,
      totalViews: 1428
    }
  });
});

// Mount the API Router under both '/api' and '/' to handle Vercel routing
app.use('/api', apiRouter);
app.use('/', apiRouter);

export default app;
