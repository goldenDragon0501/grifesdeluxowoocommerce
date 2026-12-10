"""SQLite store for runs, crawl progress, evaluations, products, images and embeddings (one file in the library)."""
import json, sqlite3, threading, time

SCHEMA = """
CREATE TABLE IF NOT EXISTS runs(
  id INTEGER PRIMARY KEY, kind TEXT, name TEXT, criteria TEXT, options TEXT,
  status TEXT, created REAL, updated REAL, stats TEXT, error TEXT);
CREATE TABLE IF NOT EXISTS crawl(
  run_id INTEGER, supplier TEXT, category_id TEXT, category_name TEXT, next_page INTEGER DEFAULT 1,
  pages_total INTEGER, done INTEGER DEFAULT 0, listings INTEGER DEFAULT 0, error TEXT,
  PRIMARY KEY(run_id, supplier, category_id));
CREATE TABLE IF NOT EXISTS listings(
  supplier TEXT, ext_id TEXT, url TEXT, title TEXT, cover_url TEXT, photo_count INTEGER,
  category_names TEXT, first_seen REAL, last_seen REAL, PRIMARY KEY(supplier, ext_id));
CREATE TABLE IF NOT EXISTS evaluations(
  run_id INTEGER, supplier TEXT, ext_id TEXT, stage TEXT, match_class TEXT, text_class TEXT, image_class TEXT,
  text_score REAL, image_score REAL, detail TEXT, product_id INTEGER, ts REAL,
  PRIMARY KEY(run_id, supplier, ext_id));
CREATE TABLE IF NOT EXISTS products(
  id INTEGER PRIMARY KEY, supplier TEXT, ext_id TEXT, url TEXT, title TEXT, description TEXT,
  category_name TEXT, fields TEXT, edits TEXT DEFAULT '{}', status TEXT, match_class TEXT,
  text_class TEXT, image_class TEXT, text_score REAL, image_score REAL, match_detail TEXT,
  dir TEXT, videos TEXT DEFAULT '[]', image_total INTEGER DEFAULT 0, image_ok INTEGER DEFAULT 0,
  image_failed INTEGER DEFAULT 0, first_run INTEGER, last_run INTEGER, created REAL, updated REAL,
  reviewed REAL, notes TEXT DEFAULT '', UNIQUE(supplier, ext_id));
CREATE TABLE IF NOT EXISTS run_products(
  run_id INTEGER, product_id INTEGER, match_class TEXT, PRIMARY KEY(run_id, product_id));
CREATE TABLE IF NOT EXISTS images(
  id INTEGER PRIMARY KEY, product_id INTEGER, position INTEGER, url TEXT, referer TEXT, orig_name TEXT,
  kind TEXT, width INTEGER, height INTEGER, path TEXT, sha256 TEXT, dhash TEXT, bytes INTEGER,
  status TEXT DEFAULT 'pending', error TEXT, attempts INTEGER DEFAULT 0, duplicate_of INTEGER,
  near_duplicate_of INTEGER, similarity REAL, selected INTEGER DEFAULT 1, featured INTEGER DEFAULT 0,
  UNIQUE(product_id, url));
CREATE INDEX IF NOT EXISTS images_sha ON images(sha256);
CREATE TABLE IF NOT EXISTS embeddings(key TEXT PRIMARY KEY, clip BLOB, dino BLOB);
CREATE TABLE IF NOT EXISTS refs(id INTEGER PRIMARY KEY, sha256 TEXT UNIQUE, source TEXT, name TEXT, kind TEXT,
  thumb TEXT, width INTEGER, height INTEGER, duration REAL);
CREATE TABLE IF NOT EXISTS ref_images(id INTEGER PRIMARY KEY, ref_id INTEGER, path TEXT UNIQUE);
CREATE TABLE IF NOT EXISTS run_refs(run_id INTEGER, ref_id INTEGER, PRIMARY KEY(run_id, ref_id));
CREATE TABLE IF NOT EXISTS ref_scores(run_id INTEGER, product_id INTEGER, ref_id INTEGER, score REAL, image_id INTEGER,
  PRIMARY KEY(run_id, product_id, ref_id));
CREATE TABLE IF NOT EXISTS cover_cache(url TEXT PRIMARY KEY, key TEXT);
CREATE TABLE IF NOT EXISTS events(id INTEGER PRIMARY KEY, ts REAL, run_id INTEGER, product_id INTEGER,
  level TEXT, msg TEXT);
"""


class Database:
    def __init__(self, path):
        self.path = path
        self.lock = threading.RLock()
        self.conn = sqlite3.connect(path, check_same_thread=False, timeout=30)
        self.conn.row_factory = sqlite3.Row
        self.conn.execute("PRAGMA journal_mode=WAL")
        self.conn.execute("PRAGMA foreign_keys=ON")
        self.conn.executescript(SCHEMA)
        self._migrate()
        self.conn.commit()

    def _migrate(self):
        cols = lambda t: {r[1] for r in self.conn.execute(f"PRAGMA table_info({t})")}
        for table, col, decl in (("products", "merged_into", "INTEGER"), ("products", "pre_merge_status", "TEXT"),
                                 ("images", "source_product_id", "INTEGER"), ("images", "role", "TEXT"),
                                 ("images", "sort", "INTEGER")):
            if col not in cols(table):
                self.conn.execute(f"ALTER TABLE {table} ADD COLUMN {col} {decl}")

    def q(self, sql, args=()):
        with self.lock:
            return [dict(r) for r in self.conn.execute(sql, args).fetchall()]

    def one(self, sql, args=()):
        rows = self.q(sql, args)
        return rows[0] if rows else None

    def x(self, sql, args=()):
        with self.lock:
            cur = self.conn.execute(sql, args)
            self.conn.commit()
            return cur.lastrowid

    # ---- runs ----------------------------------------------------------------------------------------
    def new_run(self, kind, name, criteria, options):
        now = time.time()
        return self.x("INSERT INTO runs(kind,name,criteria,options,status,created,updated,stats) VALUES(?,?,?,?,?,?,?,?)",
                      (kind, name, json.dumps(criteria, ensure_ascii=False), json.dumps(options, ensure_ascii=False),
                       "running", now, now, "{}"))

    def set_run(self, run_id, status=None, stats=None, error=None):
        sets, args = ["updated=?"], [time.time()]
        if status is not None:
            sets.append("status=?"); args.append(status)
        if stats is not None:
            sets.append("stats=?"); args.append(json.dumps(stats))
        if error is not None:
            sets.append("error=?"); args.append(error)
        self.x(f"UPDATE runs SET {','.join(sets)} WHERE id=?", (*args, run_id))

    def event(self, run_id, product_id, level, msg):
        try:
            self.x("INSERT INTO events(ts,run_id,product_id,level,msg) VALUES(?,?,?,?,?)",
                   (time.time(), run_id, product_id, level, msg[:2000]))
        except sqlite3.Error:
            pass

    # ---- products --------------------------------------------------------------------------------------
    def product(self, pid):
        p = self.one("SELECT * FROM products WHERE id=?", (pid,))
        if p:
            for k, d in (("fields", {}), ("edits", {}), ("match_detail", {}), ("videos", [])):
                try:
                    p[k] = json.loads(p[k]) if p[k] else d
                except ValueError:
                    p[k] = d
        return p

    def images(self, pid):
        return self.q("SELECT * FROM images WHERE product_id=? ORDER BY position, id", (pid,))

    def refresh_counts(self, pid):
        c = self.one("""SELECT COUNT(*) total,
                          SUM(status IN ('ok','duplicate')) ok,
                          SUM(status='failed') failed
                        FROM images WHERE product_id=? AND kind='photo'""", (pid,))
        self.x("UPDATE products SET image_total=?, image_ok=?, image_failed=?, updated=? WHERE id=?",
               (c["total"] or 0, c["ok"] or 0, c["failed"] or 0, time.time(), pid))
        return c
