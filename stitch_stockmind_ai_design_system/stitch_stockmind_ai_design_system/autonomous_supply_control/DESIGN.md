---
name: Autonomous Supply Control
colors:
  surface: '#051424'
  surface-dim: '#051424'
  surface-bright: '#2c3a4c'
  surface-container-lowest: '#010f1f'
  surface-container-low: '#0d1c2d'
  surface-container: '#122131'
  surface-container-high: '#1c2b3c'
  surface-container-highest: '#273647'
  on-surface: '#d4e4fa'
  on-surface-variant: '#c6c6ce'
  inverse-surface: '#d4e4fa'
  inverse-on-surface: '#233143'
  outline: '#8f9098'
  outline-variant: '#45464d'
  surface-tint: '#bbc6e7'
  primary: '#bbc6e7'
  on-primary: '#25304a'
  primary-container: '#0b1730'
  on-primary-container: '#76819f'
  inverse-primary: '#535e7b'
  secondary: '#b4c5ff'
  on-secondary: '#002a78'
  secondary-container: '#0053db'
  on-secondary-container: '#cdd7ff'
  tertiary: '#3fdae2'
  on-tertiary: '#003739'
  tertiary-container: '#001c1e'
  on-tertiary-container: '#009096'
  error: '#ffb4ab'
  on-error: '#690005'
  error-container: '#93000a'
  on-error-container: '#ffdad6'
  primary-fixed: '#d9e2ff'
  primary-fixed-dim: '#bbc6e7'
  on-primary-fixed: '#0f1b34'
  on-primary-fixed-variant: '#3b4662'
  secondary-fixed: '#dbe1ff'
  secondary-fixed-dim: '#b4c5ff'
  on-secondary-fixed: '#00174b'
  on-secondary-fixed-variant: '#003ea8'
  tertiary-fixed: '#65f7ff'
  tertiary-fixed-dim: '#3fdae2'
  on-tertiary-fixed: '#002021'
  on-tertiary-fixed-variant: '#004f53'
  background: '#051424'
  on-background: '#d4e4fa'
  surface-variant: '#273647'
  surface-space: '#0B1224'
  surface-depth: '#0B1730'
  surface-panel: '#14233F'
  accent-electric: '#3678FF'
  signal-cyan: '#48E0E8'
  alert-coral: '#FF855E'
  status-success: '#10B981'
  status-warning: '#F59E0B'
  status-danger: '#EF4444'
  text-primary: '#F8FAFC'
  text-muted: '#64748B'
  border-subtle: '#1E293B'
  border-interactive: '#334155'
typography:
  display-lg:
    fontFamily: Manrope
    fontSize: 32px
    fontWeight: '700'
    lineHeight: 40px
    letterSpacing: -0.02em
  display-lg-mobile:
    fontFamily: Manrope
    fontSize: 26px
    fontWeight: '700'
    lineHeight: 32px
    letterSpacing: -0.015em
  headline-xl:
    fontFamily: Manrope
    fontSize: 24px
    fontWeight: '600'
    lineHeight: 32px
    letterSpacing: -0.015em
  headline-lg:
    fontFamily: Manrope
    fontSize: 20px
    fontWeight: '600'
    lineHeight: 28px
    letterSpacing: -0.01em
  headline-sm:
    fontFamily: Manrope
    fontSize: 16px
    fontWeight: '600'
    lineHeight: 24px
    letterSpacing: -0.005em
  kpi-value:
    fontFamily: Manrope
    fontSize: 28px
    fontWeight: '700'
    lineHeight: 34px
    letterSpacing: -0.02em
  body-lg:
    fontFamily: Inter
    fontSize: 16px
    fontWeight: '400'
    lineHeight: 24px
  body-md:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: '400'
    lineHeight: 20px
  body-sm:
    fontFamily: Inter
    fontSize: 13px
    fontWeight: '400'
    lineHeight: 18px
  data-mono:
    fontFamily: Inter
    fontSize: 13px
    fontWeight: '500'
    lineHeight: 18px
    letterSpacing: 0.01em
  label-md:
    fontFamily: Inter
    fontSize: 12px
    fontWeight: '600'
    lineHeight: 16px
    letterSpacing: 0.02em
  label-xs:
    fontFamily: Inter
    fontSize: 11px
    fontWeight: '600'
    lineHeight: 14px
    letterSpacing: 0.04em
rounded:
  sm: 0.25rem
  DEFAULT: 0.5rem
  md: 0.75rem
  lg: 1rem
  xl: 1.5rem
  full: 9999px
spacing:
  gutter: 1rem
  gutter-desktop: 1.5rem
  margin: 1rem
  margin-desktop: 2rem
  space-xs: 0.25rem
  space-sm: 0.5rem
  space-md: 1rem
  space-lg: 1.5rem
  space-xl: 2rem
  space-2xl: 3rem
---

## Brand & Style

The design system establishes an enterprise-grade command-and-control paradigm for mission-critical logistics, warehousing, and predictive inventory planning. The operational baseline demands 80% disciplined functional rigor—absolute clarity, dense tabular scannability, structural predictability, and rapid keyboard or touch execution—balanced by 20% controlled technical flair through kinetic telemetry, real-time node illumination, and autonomous AI copilot indicators.

The design movement combines **Deep Midnight Utilitarianism** with **Telemetry Precision**. The interface eliminates indiscriminate glassmorphism and decorative gradients in favor of structured dark navy canvas tiers, crisp perimeter strokes, and deliberate optical signals. High-density data grids cohere alongside floating predictive trajectories, presenting autonomous logistics insights with executive authority and industrial dependability.

## Colors

Color is applied systematically to enforce semantic clarity and prevent sensory fatigue across 24/7 mission control shifts:

- **Structural Foundations**: `surface-space` (`#0B1224`) and `surface-depth` (`#0B1730`) define canvas boundaries, permanent navigations, and global backdrops. `surface-panel` (`#14233F`) provides elevated structure for cards, data grids, and modals.
- **Operational Action**: `secondary_color_hex` (`#2563EB`) and `accent-electric` (`#3678FF`) are reserved strictly for interactive user actions—primary commits, active filters, selected node states, and focal execution buttons.
- **Autonomous Telemetry & AI**: `signal-cyan` (`#48E0E8`) represents real-time system intelligence, dynamic freight transit coordinates, automated replenishment triggers, and conversational copilot status. It is never used as standard link text or inert card backgrounds.
- **Intervention Alerts**: `alert-coral` (`#FF855E`) signals inventory anomalies, stock-out risks, and urgent predictive flags requiring human triage.
- **Operational Status Quad**: `status-success` (`#10B981`) for nominal/in-stock volumes; `status-warning` (`#F59E0B`) for threshold limits; `status-danger` (`#EF4444`) for critical stock ruptures; `accent-electric` (`#3678FF`) for overstock redistribution.

## Typography

The typographic hierarchy enforces high-velocity situational awareness across dense computational surfaces:

- **Executive Headers & KPI Display**: `Manrope` delivers geometric, wide-aperture numbers and crisp title forms that command focus without sacrificing structural compactness.
- **Tabular Data & Telemetry Rules**: All logistics metrics, quantities, run-rates, and financial values must render with `font-variant-numeric: tabular-nums lining-nums` via `data-mono` or `kpi-value` to guarantee absolute horizontal alignment across dynamic inventory columns.
- **Operational Density**: Table cells, status tags, and metadata captions leverage `Inter` at `11px` to `14px` with tightened line heights, allowing maximum line economy while strictly maintaining WCAG 2.2 contrast thresholds against dark panel backdrops.

## Layout & Spacing

The layout model is governed by a **high-density responsive operational grid** optimized for rapid screen scanning and deep operational workflows:

- **Grid Architecture**: Standard viewports utilize an asymmetric 12-column system anchored by a collapsible persistent navigation spine (`240px` expanded, `72px` collapsed). 
- **Density Adaptation**:
  - **Desktop (1440px+)**: 4-column KPI distribution, multi-pane logistics telemetry maps, and dense tabular matrices with `margin-desktop` (32px) and `gutter-desktop` (24px).
  - **Laptop/Tablet (768px - 1439px)**: Automatic reflow of KPI cards into a 2x2 grid, collapsible filter drawers, and horizontally scrollable operational ledgers with `gutter` (16px).
  - **Handheld Operations (< 768px)**: Single-column linear layout prioritizing critical stock alerts and fast action buttons, reducing canvas margin to `margin` (16px).
- **Rhythm**: All cell padding, header heights (`56px`), and input dimensions follow an exact 4px sub-grid (`space-xs` = 4px, `space-sm` = 8px, `space-md` = 16px).

## Elevation & Depth

Visual hierarchy does not rely on heavy blur effects or diffuse skeuomorphic drops. Instead, this design system establishes structural altitude through **calibrated tonal surface layering** and **luminescent telemetry borders**:

- **Layer 0 (Canvas Base)**: `#0B1224` provides deep spatial absorption, hosting background gridlines and canvas coordinate origins.
- **Layer 1 (Card & Module Slabs)**: `#0B1730` elevated with a continuous `1px solid #1E293B` stroke. Internal panel fills leverage `#14233F` for secondary grouping.
- **Layer 2 (Interactive Flyouts & Context Drawers)**: `#14233F` with an outer border of `#334155` and a tight ambient drop: `0px 8px 24px -4px rgba(2, 6, 23, 0.65)`.
- **Layer 3 (Modal Dialogues & Critical Intervention)**: `#14233F` bordered with `#3678FF` at 40% alpha, reinforced by `0px 16px 36px -8px rgba(0, 0, 0, 0.85)`.
- **Telemetry Glow**: AI nodes, active route segments, and high-consequence alert states use focused optical halos rather than diffuse blurs (e.g., `0px 0px 8px rgba(72, 224, 232, 0.35)` for AI telemetry, and `0px 0px 8px rgba(255, 133, 94, 0.40)` for critical stock anomalies).

## Shapes

The design system employs **Roundedness Level 2** (`0.5rem` / `8px` baseline) to maintain clean industrial precision without severe edges:

- **Inputs, Buttons, and Status Chips**: Exact `8px` (`0.5rem`) corner radius, preserving a compact, modular silhouette that fits tabular grids seamlessly.
- **Cards, Panels, and Warehousing Modules**: Standardized to `12px` to `16px` (`rounded-lg` / `rounded-xl`) for structural containment.
- **Autonomous AI Indicators**: Precise concentric rings and circular endpoints (`9999px`) creating distinct geometric contrast against rectangular operational tables.
- **Stroke Treatment**: Universal `1px` crisp structural line-work. No thick outer strokes except when an element enters a focused keyboard state or an active route is pinned.

## Components

### Buttons
- **Primary Operational CTA**: Solid `accent-electric` (`#3678FF`) or `#2563EB`, text `#FFFFFF`, radius `8px`, height `40px` (desktop) or `44px` (touch). Active click triggers micro-scale compression (0.98x) over `80ms`.
- **Secondary / Panel Action**: Background `#14233F`, border `1px solid #334155`, text `#F8FAFC`. Hover switches border to `#3678FF`.
- **AI Copilot Action**: Background `#0B1730`, border `1px solid #48E0E8`, text `#48E0E8` with a restrained 4px inner cyan ambient glow.

### Status Chips & Badges
- **Strict Semantic Pill**: Height `24px`, padding `0 10px`, radius `6px`, font `label-xs` (`uppercase`, tracking `0.04em`).
  - *In Stock (Normal)*: Border and text `#10B981`, background `rgba(16, 185, 129, 0.12)`.
  - *Alert / Restock*: Border and text `#F59E0B`, background `rgba(245, 158, 11, 0.12)`.
  - *Rupture / Stock-out*: Border and text `#EF4444`, background `rgba(239, 68, 68, 0.14)`.
  - *Overstock*: Border and text `#3678FF`, background `rgba(54, 120, 255, 0.12)`.

### High-Density Data Tables
- Row height fixed at `44px` for standard mode, `38px` for ultra-dense logs.
- Dividers use `1px solid #1E293B`. Alternate row striping is omitted; rows indicate selection through a solid left-edge indicator (`3px #3678FF`) and background tint `#14233F`.
- Numerical columns right-align with `font-variant-numeric: tabular-nums`.

### AI Copilot Node
- Embedded geometric glyph consisting of dual concentric vector arcs orbiting an illuminated focal kernel (`#48E0E8`).
- Rotates smoothly (`2400ms` cycle) during background data regression; flashes once with `alert-coral` (`#FF855E`) when an anomaly threshold breaches tolerances.

### Form Inputs & Search Fields
- Dark structural wells: background `#0B1224`, border `1px solid #1E293B`, height `40px`, text `#F8FAFC`, placeholder `#64748B`.
- Focus state instantly swaps border to `#3678FF` with an immediate zero-offset ring `0 0 0 1px #3678FF`.

### Checkboxes & Radio Selectors
- Standard `16x16px` squared-off control with a `4px` radius. Resting state uses border `1.5px solid #334155` on `#0B1224`. Checked state activates `#2563EB` fill with an optical white check glyph.