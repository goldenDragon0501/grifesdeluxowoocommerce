"""Supplier adapters. To add a supplier website: subclass SupplierAdapter, register it below, add it to config.json."""


def get_adapter_class(name):
    if name == "yupoo":
        from .yupoo import YupooAdapter
        return YupooAdapter
    if name == "localfolder":
        from .localfolder import LocalFolderAdapter
        return LocalFolderAdapter
    raise SystemExit(f"Unknown adapter type '{name}' (available: yupoo, localfolder)")
