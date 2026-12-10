"""Launcher: works with the embeddable Python (which ignores the current directory on sys.path)."""
import os, sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from acquire.__main__ import main  # noqa: E402

if __name__ == "__main__":
    main()
