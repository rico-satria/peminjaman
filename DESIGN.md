# DESIGN.md: Arsip Sekolah Hangat (SMK SMTI Padang)

> Design Read: Operational school asset-lending web application for SMK SMTI Padang teachers, staff, and sarpras officers, in a Warm Institutional Ledger style, Dial: ENERGY 1 / RHYTHM 2 / MOTION 1.

## Dial

- `Dial: ENERGY 1 / RHYTHM 2 / MOTION 1`
- **ENERGY 1 (Calm):** Everyday institutional utility designed for speed, legibility, and zero visual fatigue.
- **RHYTHM 2 (Consistent with purposeful breaks):** Shared shell and ledger rules across screens, with distinct layouts per screen job (action-queue dashboard, filterable catalog with basket, split QR workbench on handover, dense tables on reports).
- **MOTION 1 (Hover and crisp transitions only):** Subtle 150ms hover/focus transitions, drawer slide, and modal fade; zero endless loops or decorative entrances. Respects `prefers-reduced-motion: reduce`.

## Identity & Motif

- **Brand:** Peminjaman Barang SMK SMTI Padang (using the official `assets/logo-smti-padang.png` emblem).
- **Identity Motif:** *Warm Institutional Ledger*: crisp `1px` warm-stone rules (`#DDD3C2`), flat archival paper surfaces (`#FFFDF8` on `#F6F1E7`), monospace tabular asset codes (`IBM Plex Mono`), and a single `3px` warm brass index bar (`#C98A1C`) marking active navigation and urgent queue items.
- **Anti-Clutter Rule:** Minimal elevation; cards sit flat on the paper canvas with `1px` borders instead of floating shadows. Shadows are reserved strictly for dialogs and popovers.

## Color Palette (3 Core Colors + 1 Deliberate Accent)

All text pairings meet WCAG AA (`>= 4.5:1` normal text, `>= 3.0:1` large text and UI boundaries).

- **Core 1 (Paper & Surface):**
  - Canvas background: `#F6F1E7`
  - Card / Panel surface: `#FFFDF8`
  - Subtle ledger / header tint: `#EFE8DA`
  - Hairline divider: `#DDD3C2`
  - Control border (`>= 3.7:1` against `#FFFDF8`): `#8B8170`
- **Core 2 (Institutional Forest):**
  - Deep forest sidebar: `#164435`
  - Primary action / brand green (`7.83:1` with white): `#1F5C48`
  - Primary hover: `#174737`
- **Core 3 (Ink & Muted Ink):**
  - Primary text (`12.73:1` on `#F6F1E7`): `#1B2E26`
  - Secondary / muted text (`6.31:1` on `#F6F1E7`, `6.99:1` on `#FFFDF8`): `#4F5B54`
- **Deliberate Accent (1 only, used sparingly):**
  - Warm brass (`#C98A1C` for active left-border index & primary focus/highlight; `#1B2E26` on `#C98A1C` = `4.87:1`)
  - Brass tint badge text (`6.25:1` on `#FBF0D6`): `#7D4E06`
- **Semantic Status Tokens (always paired with text labels, never color alone):**
  - Success / Available: `#185E43` on `#E2F2EA` (`6.66:1`)
  - Warning / Pending / Maintenance: `#7D4E06` on `#FBF0D6` (`6.25:1`)
  - Danger / Overdue / Rejected / Damaged: `#9E2836` on `#FCE6E8` (`6.27:1`)
  - Info / Borrowed: `#164E7A` on `#E4EFF8` (`7.49:1`)

## Typography

- **UI Sans:** `"Plus Jakarta Sans", "Segoe UI", system-ui, -apple-system, sans-serif`, chosen for crisp Indonesian legibility, clear geometric proportions, and balanced weights across forms and dense tables.
- **Technical Monospace:** `"IBM Plex Mono", ui-monospace, SFMono-Regular, monospace` (`font-variant-numeric: tabular-nums`), used strictly for asset codes, BMN numbers, loan numbers, QR codes, and table dates, never for display headlines.
- **Scale:** Minimum body `15px`, helper/meta `12px-13px` (never `9px` or `10px` illegible micro-labels), fluid headings using `clamp()`.

## Radii & Layout Rules

- **Radii:** Cards/Panels `10px`, Inputs/Buttons `8px`, Badges `6px` (avoiding uniform pill-shaped everything).
- **Touch & Keyboard:** All interactive controls have `>= 44px` minimum tap target height on touch/mobile, `cursor: pointer` on enabled controls, `cursor: not-allowed` on disabled controls, and high-contrast `:focus-visible` outlines (`2px solid #1F5C48` + `2px` offset) that survive `forced-colors` mode.
- **Responsive Breakpoints (3 continuous states):**
  - Wide desktop (`> 1080px`): fixed `260px` forest sidebar + full multi-column workbenches.
  - Tablet / small laptop (`721px - 1080px`): collapsible/drawer sidebar or compact 2-column grids so cards never cram.
  - Mobile (`<= 720px`): off-canvas navigation drawer with Escape + focus return, single-column stacked forms and cards, horizontal-scroll-safe tables with visible cues, zero page horizontal overflow.
