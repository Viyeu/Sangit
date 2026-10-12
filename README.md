# SangIT VPS Panel

Windows VPS Panel nhẹ cho Node.js + PM2 + Caddy, quản lý project, domain/HTTPS, File Manager, cập nhật và GitHub Sync/Release.

## Current release

**v1.8.2-rc.6 — Audit Hardening**

- Revalidate stored project path trước File Manager, GitHub Sync/Release và updater để chặn junction/symlink escape sau khi lưu.
- GitHub Release fail-closed với `.npmrc`, token/session/cookie/appstate/credential và các thư mục credential phổ biến nếu bị Git track.
- `trust proxy` cập nhật theo `panelPublic` ngay trong runtime và chỉ tin reverse proxy loopback.
- Update và GitHub Release dùng shared per-project operation lock để tránh race commit/version.
- Giữ nguyên PM2/Caddy/File Manager/GitHub device-auth contract và không thêm dependency.

Verification của artifact rc.6: smoke **74/74 PASS**, focused fixtures **12/12 PASS**, release manifest **220/220 PASS**.

Tài liệu chính nằm trong source release: `README.md`, `docs/README.md`, `docs/LAM_TIEP_DOC_TRUOC.md`, `docs/STABLE-CHECKLIST-v1.8.2-rc.6.md`.
