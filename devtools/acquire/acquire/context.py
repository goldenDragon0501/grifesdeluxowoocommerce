"""Loads config.json and builds the shared objects (DB, HTTP client, adapters, logger) every command uses."""
import json, os, sys, time, threading

from .db import Database
from .net import Client

APP_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DEFAULT_CONFIG = os.path.join(APP_DIR, "config.json")
SEARCH_DIR = os.path.join(APP_DIR, "searches")


class Context:
    def __init__(self, config_path=None, library=None, quiet=False):
        self.config_path = config_path or os.environ.get("ACQUIRE_CONFIG") or DEFAULT_CONFIG
        with open(self.config_path, encoding="utf-8") as f:
            self.cfg = json.load(f)
        self.library = os.path.abspath(library or os.environ.get("ACQUIRE_LIBRARY") or self.cfg["library_dir"])
        os.makedirs(self.library, exist_ok=True)
        self.db = Database(os.path.join(self.library, "library.sqlite"))
        self.quiet = quiet
        self._log_lock = threading.Lock()
        self._logfile = os.path.join(self.library, "acquire.log")
        self.client = Client(self.cfg, log=self.log)
        self._adapters = {}
        self._vision = None
        self.run_id = None

    # ---- logging (never logs request headers, cookies or credentials) -------------------------------
    def log(self, msg, level="info", product_id=None):
        line = f"{time.strftime('%Y-%m-%d %H:%M:%S')} [{level}] {msg}"
        with self._log_lock:
            if not self.quiet or level != "debug":
                try:
                    print(line, flush=True)
                except UnicodeEncodeError:
                    print(line.encode("ascii", "replace").decode(), flush=True)
            with open(self._logfile, "a", encoding="utf-8") as f:
                f.write(line + "\n")
        if level in ("warn", "error"):
            self.db.event(self.run_id, product_id, level, msg)

    # ---- suppliers -----------------------------------------------------------------------------------
    def supplier_keys(self):
        return list(self.cfg.get("suppliers", {}).keys())

    def adapter(self, key):
        if key not in self._adapters:
            conf = self.cfg["suppliers"].get(key)
            if not conf:
                raise SystemExit(f"Unknown supplier '{key}'. Configured: {', '.join(self.supplier_keys())}")
            from .adapters import get_adapter_class
            self._adapters[key] = get_adapter_class(conf["adapter"])(key, conf, self)
        return self._adapters[key]

    # ---- vision (loaded lazily, only when a search uses reference images) ----------------------------
    def vision(self):
        if self._vision is None:
            from .vision import Vision
            self._vision = Vision(self)
        return self._vision


def setup_console():
    for s in (sys.stdout, sys.stderr):
        try:
            s.reconfigure(encoding="utf-8", errors="replace")
        except Exception:
            pass
