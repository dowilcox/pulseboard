/**
 * Harbor design tokens — source of truth for the PulseBoard theme.
 *
 * Harbor ships in two color schemes with the same shape: `harborLight` (the
 * original blue-slate canvas with cream cards) and `harborDark` (the same
 * hues at night: deep slate canvas, raised slate cards, lifted indigo and
 * copper). Dark is the default.
 *
 * Components never read a scheme directly. `harbor.*` color tokens are CSS
 * custom properties (`var(--hb-…)`) whose values switch with the
 * `data-color-scheme` attribute on <html>, so `sx={{ color: harbor.sub }}`
 * is correct in both schemes. The MUI palette is derived from the same
 * oklch values (see ./index.ts), so `primary.main`, `text.secondary`, etc.
 * also follow the scheme.
 *
 * Every text/surface and UI-graphic pairing is checked against WCAG 2.1 AA
 * (4.5:1 text, 3:1 UI graphics) by `harbor.contrast.test.ts` — run
 * `npm run test:run -- harbor` after changing any value here.
 *
 * Light-scheme rules carried over from the original audit: muted text on
 * `well` surfaces must use `sub`, not `faint`. Dark-scheme text tokens pass
 * on every surface, wells included.
 */

/* ------------------------------------------------------------------ */
/* Color schemes                                                       */
/* ------------------------------------------------------------------ */

const harborLightColors = {
    // Neutrals (blue-slate)
    canvas: "oklch(88% 0.011 245)", // app/page background
    well: "oklch(84.5% 0.013 245)", // column wells (inset surfaces)
    card: "oklch(98.5% 0.004 240)", // cards, panels, inputs
    cardBorder: "oklch(93% 0.009 245)", // hairline dividers inside cards
    // Hairlines on the canvas itself (sidebar sections, app bar bottom).
    chromeDivider: "rgba(34, 41, 53, 0.08)",
    track: "oklch(91.5% 0.011 245)", // progress tracks, neutral chips on cards
    countBg: "oklch(92% 0.011 245)", // count badges, inputs, comment wells, date chips
    ink: "oklch(28% 0.025 260)", // primary text
    sub: "oklch(45% 0.022 255)", // secondary text; muted text on wells
    faint: "oklch(48% 0.02 252)", // tertiary text — at the AA floor on canvas

    // Functional greys tuned for WCAG on `card`/`countBg`.
    disabledText: "#646d78", // still readable de-emphasised text
    inputBorder: "#78818c", // ≥3:1 field boundary (1.4.11)

    // Interaction overlays (translucent, laid over any surface)
    hover: "rgba(34, 41, 53, 0.05)",
    hoverStrong: "rgba(34, 41, 53, 0.1)",
    selected: "rgba(57, 89, 166, 0.12)",
    scrollbar: "oklch(70% 0.02 250)",
    backdrop: "oklch(22% 0.025 260 / 0.45)",

    // Accents
    accent: "oklch(48% 0.13 265)", // indigo — buttons, links, progress, checkboxes
    accentDark: "oklch(40% 0.13 265)", // emphasis: hover fill, link text on tints
    onAccent: "oklch(100% 0 0)", // text/icons on an `accent` fill
    secondary: "oklch(56% 0.13 50)", // copper — warning warmth, 70–94% workload
    secondaryDot: "oklch(55% 0.13 50)", // In Progress column dot, High-priority
    danger: "oklch(53% 0.17 25)", // ≥95% workload, error fills
    onDanger: "oklch(100% 0 0)",
    dangerText: "oklch(48% 0.16 25)", // destructive/overdue text on cards
    success: "oklch(52% 0.11 155)", // <70% workload, Done dot
    onSuccess: "oklch(100% 0 0)",
    successText: "oklch(42% 0.1 155)", // positive deltas
    star: "oklch(56% 0.13 50)", // starred-board star

    // Priority (icon + label text on cards)
    priority: {
        urgent: "oklch(53% 0.17 25)",
        high: "#ac571d",
        medium: "oklch(48% 0.13 265)",
        low: "oklch(48% 0.02 252)",
    },

    // Column dots
    colDots: {
        backlog: "oklch(52% 0.02 250)",
        todo: "oklch(48% 0.13 265)",
        progress: "oklch(55% 0.13 50)",
        done: "oklch(52% 0.11 155)",
    },

    // Due-soon chip
    dueSoon: { fg: "oklch(44% 0.11 50)", bg: "oklch(92% 0.055 55)" },

    // Status pills (fg on tinted bg)
    status: {
        backlog: { fg: "oklch(45% 0.022 255)", bg: "oklch(92% 0.011 245)" },
        todo: { fg: "oklch(40% 0.1 265)", bg: "oklch(92% 0.045 265)" },
        inProgress: { fg: "oklch(42% 0.1 50)", bg: "oklch(92% 0.055 55)" },
        done: { fg: "oklch(40% 0.09 155)", bg: "oklch(92% 0.05 155)" },
    },

    // Built-in label pills — tinted: fg on a bg of the same hue
    labels: {
        enhancement: { fg: "oklch(40% 0.09 215)", bg: "oklch(92% 0.045 215)" },
        newFeature: { fg: "oklch(40% 0.1 300)", bg: "oklch(92% 0.05 300)" },
        security: { fg: "oklch(42% 0.1 75)", bg: "oklch(92% 0.06 80)" },
        needsTesting: { fg: "oklch(42% 0.1 50)", bg: "oklch(92% 0.055 55)" },
        blocked: { fg: "oklch(98% 0.005 30)", bg: "oklch(53% 0.17 25)" },
    },

    // Tinted icon chips (dashboard stat cards, alerts)
    tints: {
        indigo: { fg: "oklch(40% 0.1 265)", bg: "oklch(92% 0.045 265)" },
        red: { fg: "oklch(42% 0.12 25)", bg: "oklch(92% 0.05 25)" },
        green: { fg: "oklch(40% 0.09 155)", bg: "oklch(92% 0.05 155)" },
        copper: { fg: "oklch(42% 0.1 50)", bg: "oklch(92% 0.055 55)" },
    },

    // Bases that user-chosen colors (labels, custom-field options) are
    // mixed toward — see utils/colorTint.ts.
    tintBase: {
        fg: "rgb(20, 25, 35)",
        bg: "rgb(235, 238, 242)",
        fgAmount: "36%", // share of the user color in the text
        bgAmount: "18%", // share of the user color in the pill
    },

    // Elevation
    cardShadow:
        "0 4px 14px -6px oklch(40% 0.03 60 / 0.18), 0 1px 2px oklch(40% 0.03 60 / 0.08)",
    cardShadowHover:
        "0 6px 18px -6px oklch(40% 0.03 60 / 0.18), 0 1px 2px oklch(40% 0.03 60 / 0.08)",
    chipShadow: "0 1px 2px oklch(40% 0.03 60 / 0.1)",
    dragShadow: "0 10px 18px rgba(34, 41, 53, 0.18)",
};

export type HarborColors = typeof harborLightColors;

const harborDarkColors: HarborColors = {
    // Neutrals — same blue-slate hue, inverted lightness. Wells sit below
    // the canvas and cards rise above it, as in the light scheme.
    canvas: "oklch(21.5% 0.017 255)",
    well: "oklch(18% 0.015 255)",
    card: "oklch(26.5% 0.019 255)",
    cardBorder: "oklch(33% 0.019 255)",
    chromeDivider: "oklch(100% 0 0 / 0.08)",
    track: "oklch(38% 0.02 255)", // light enough that empty progress segments read on cards
    countBg: "oklch(32% 0.02 255)",
    ink: "oklch(95% 0.007 250)",
    sub: "oklch(83% 0.014 250)",
    faint: "oklch(77% 0.016 250)",

    disabledText: "oklch(72% 0.014 250)",
    inputBorder: "oklch(60% 0.02 252)",

    hover: "oklch(100% 0 0 / 0.06)",
    hoverStrong: "oklch(100% 0 0 / 0.1)",
    selected: "oklch(76% 0.11 268 / 0.16)",
    scrollbar: "oklch(42% 0.02 255)",
    backdrop: "oklch(8% 0.01 255 / 0.6)",

    accent: "oklch(76% 0.11 268)",
    accentDark: "oklch(84% 0.08 268)", // lighter = more emphasis on dark
    onAccent: "oklch(20% 0.04 268)",
    secondary: "oklch(78% 0.12 58)",
    secondaryDot: "oklch(74% 0.13 55)",
    danger: "oklch(70% 0.16 25)",
    onDanger: "oklch(18% 0.03 25)",
    dangerText: "oklch(77% 0.13 25)",
    success: "oklch(73% 0.13 155)",
    onSuccess: "oklch(18% 0.03 155)",
    successText: "oklch(80% 0.12 155)",
    star: "oklch(80% 0.13 70)",

    priority: {
        urgent: "oklch(74% 0.15 25)",
        high: "oklch(78% 0.12 58)",
        medium: "oklch(76% 0.11 268)",
        low: "oklch(77% 0.016 250)",
    },

    colDots: {
        backlog: "oklch(68% 0.02 250)",
        todo: "oklch(72% 0.12 268)",
        progress: "oklch(74% 0.13 55)",
        done: "oklch(72% 0.13 155)",
    },

    dueSoon: { fg: "oklch(86% 0.09 65)", bg: "oklch(36% 0.07 55)" },

    status: {
        backlog: { fg: "oklch(85% 0.014 250)", bg: "oklch(36% 0.02 255)" },
        todo: { fg: "oklch(87% 0.07 268)", bg: "oklch(35% 0.075 268)" },
        inProgress: { fg: "oklch(87% 0.08 60)", bg: "oklch(36% 0.07 55)" },
        done: { fg: "oklch(87% 0.08 155)", bg: "oklch(35% 0.06 155)" },
    },

    labels: {
        enhancement: { fg: "oklch(87% 0.07 215)", bg: "oklch(35% 0.06 215)" },
        newFeature: { fg: "oklch(87% 0.07 300)", bg: "oklch(35% 0.07 300)" },
        security: { fg: "oklch(87% 0.08 80)", bg: "oklch(36% 0.06 80)" },
        needsTesting: { fg: "oklch(87% 0.08 60)", bg: "oklch(36% 0.07 55)" },
        blocked: { fg: "oklch(98% 0.005 30)", bg: "oklch(50% 0.17 25)" },
    },

    tints: {
        indigo: { fg: "oklch(87% 0.07 268)", bg: "oklch(35% 0.075 268)" },
        red: { fg: "oklch(87% 0.07 25)", bg: "oklch(36% 0.08 25)" },
        green: { fg: "oklch(87% 0.08 155)", bg: "oklch(35% 0.06 155)" },
        copper: { fg: "oklch(87% 0.08 60)", bg: "oklch(36% 0.07 55)" },
    },

    tintBase: {
        fg: "oklch(97% 0.005 250)",
        bg: "oklch(25% 0.019 255)",
        fgAmount: "32%",
        bgAmount: "24%",
    },

    // Shadows barely read on dark surfaces, so cards also get a faint top
    // highlight to separate them from the canvas.
    cardShadow:
        "0 4px 14px -6px oklch(0% 0 0 / 0.55), 0 1px 2px oklch(0% 0 0 / 0.4), inset 0 1px 0 oklch(100% 0 0 / 0.05)",
    // Raised/floating surfaces (hovered cards, menus, popovers) also get a
    // hairline ring so their edge reads against the dark board.
    cardShadowHover:
        "0 8px 22px -6px oklch(0% 0 0 / 0.65), 0 1px 2px oklch(0% 0 0 / 0.45), 0 0 0 1px oklch(100% 0 0 / 0.08)",
    chipShadow: "0 1px 2px oklch(0% 0 0 / 0.35)",
    dragShadow: "0 12px 24px oklch(0% 0 0 / 0.55)",
};

export const harborLight: HarborColors = harborLightColors;
export const harborDark: HarborColors = harborDarkColors;

export type HarborScheme = "light" | "dark";

export const harborSchemes: Record<HarborScheme, HarborColors> = {
    light: harborLight,
    dark: harborDark,
};

/* ------------------------------------------------------------------ */
/* CSS custom properties                                               */
/* ------------------------------------------------------------------ */

type Leaves<T> = {
    [K in keyof T]: T[K] extends string ? string : Leaves<T[K]>;
};

function varName(path: string[]): string {
    return `--hb-${path.map((p) => p.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`)).join("-")}`;
}

function mapToVars<T extends object>(obj: T, path: string[] = []): Leaves<T> {
    const out: Record<string, unknown> = {};
    for (const [key, value] of Object.entries(obj)) {
        out[key] =
            typeof value === "string"
                ? `var(${varName([...path, key])})`
                : mapToVars(value as object, [...path, key]);
    }
    return out as Leaves<T>;
}

/** Flatten a scheme into `{ "--hb-…": value }` declarations. */
export function harborCssVars(
    colors: object,
    path: string[] = [],
): Record<string, string> {
    const out: Record<string, string> = {};
    for (const [key, value] of Object.entries(colors)) {
        if (typeof value === "string") {
            out[varName([...path, key])] = value;
        } else {
            Object.assign(out, harborCssVars(value as object, [...path, key]));
        }
    }
    return out;
}

/* ------------------------------------------------------------------ */
/* Public token object                                                 */
/* ------------------------------------------------------------------ */

export const harbor = {
    ...mapToVars(harborLightColors),

    // Typography
    headingFont: '"Bricolage Grotesque", "Helvetica Neue", "Arial", sans-serif',
    bodyFont: '"Schibsted Grotesk", "Helvetica Neue", "Arial", sans-serif',

    // Geometry
    radius: {
        well: 18,
        card: 14,
        panel: 16,
        tile: 12,
        control: 10,
        checkbox: 6,
        pill: 999,
    },
} as const;

/** Avatar fallback colors — white initials, contrast-audited (≥4.5:1). */
export const harborAvatarColors = [
    "#b43d7a",
    "#3a66b5",
    "#2f7d52",
    "#8f6e2a",
] as const;

/** Deterministic avatar color for a user (stable across the app). */
export function harborAvatarColor(seed: string): string {
    let hash = 0;
    for (let i = 0; i < seed.length; i++) {
        hash = (hash * 31 + seed.charCodeAt(i)) | 0;
    }
    return harborAvatarColors[Math.abs(hash) % harborAvatarColors.length];
}
