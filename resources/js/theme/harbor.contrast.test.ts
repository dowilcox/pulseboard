import { describe, expect, it } from "vitest";
import { LABEL_COLORS } from "@/constants/labelColors";
import { contrastRatio, mixSrgb } from "./color";
import {
    harborAvatarColors,
    harborSchemes,
    type HarborColors,
    type HarborScheme,
} from "./harbor";

/**
 * WCAG 2.1 AA audit of the Harbor tokens, for both color schemes:
 * 4.5:1 for text (1.4.3), 3:1 for UI component boundaries and meaningful
 * graphics (1.4.11). Each pair below mirrors how the tokens are used.
 */

const TEXT = 4.5;
const GRAPHIC = 3;

type Pair = [label: string, fg: string, bg: string, min: number];

function pairs(scheme: HarborScheme, c: HarborColors): Pair[] {
    const out: Pair[] = [];
    const surfaces = {
        canvas: c.canvas,
        card: c.card,
        countBg: c.countBg,
        track: c.track,
    };

    // Body text on every raised surface.
    const textTokens = {
        ink: c.ink,
        sub: c.sub,
        faint: c.faint,
        accent: c.accent,
        accentDark: c.accentDark,
        dangerText: c.dangerText,
        successText: c.successText,
    };
    for (const [tName, fg] of Object.entries(textTokens)) {
        for (const [sName, bg] of Object.entries(surfaces)) {
            out.push([`${tName} on ${sName}`, fg, bg, TEXT]);
        }
    }

    // Wells: light mode allows only ink/sub there; dark allows every token.
    const wellText =
        scheme === "light"
            ? { ink: c.ink, sub: c.sub }
            : { ...textTokens, disabledText: c.disabledText };
    for (const [tName, fg] of Object.entries(wellText)) {
        out.push([`${tName} on well`, fg, c.well, TEXT]);
    }

    out.push(["disabledText on card", c.disabledText, c.card, TEXT]);
    out.push(["ink on selected-ish card", c.ink, c.card, TEXT]);

    for (const [name, color] of Object.entries(c.priority)) {
        out.push([`priority.${name} on card`, color, c.card, TEXT]);
    }

    // Filled controls.
    out.push(["onAccent on accent", c.onAccent, c.accent, TEXT]);
    out.push(["onAccent on accentDark", c.onAccent, c.accentDark, TEXT]);
    out.push(["onDanger on danger", c.onDanger, c.danger, TEXT]);
    out.push(["onSuccess on success", c.onSuccess, c.success, TEXT]);

    // Tinted pills.
    const tinted = {
        dueSoon: c.dueSoon,
        ...Object.fromEntries(
            Object.entries(c.status).map(([k, v]) => [`status.${k}`, v]),
        ),
        ...Object.fromEntries(
            Object.entries(c.labels).map(([k, v]) => [`labels.${k}`, v]),
        ),
        ...Object.fromEntries(
            Object.entries(c.tints).map(([k, v]) => [`tints.${k}`, v]),
        ),
    } as Record<string, { fg: string; bg: string }>;
    for (const [name, { fg, bg }] of Object.entries(tinted)) {
        out.push([`${name} fg on bg`, fg, bg, TEXT]);
    }

    // UI graphics: field outlines, focus ring, status dots, star.
    out.push(["inputBorder on card", c.inputBorder, c.card, GRAPHIC]);
    out.push(["inputBorder on countBg", c.inputBorder, c.countBg, GRAPHIC]);
    for (const [sName, bg] of Object.entries({
        canvas: c.canvas,
        card: c.card,
        well: c.well,
    })) {
        out.push([`accent (focus ring) on ${sName}`, c.accent, bg, GRAPHIC]);
        out.push([`star on ${sName}`, c.star, bg, GRAPHIC]);
        out.push([`secondary on ${sName}`, c.secondary, bg, GRAPHIC]);
        out.push([`danger on ${sName}`, c.danger, bg, GRAPHIC]);
        out.push([`success on ${sName}`, c.success, bg, GRAPHIC]);
        for (const [dName, dot] of Object.entries(c.colDots)) {
            out.push([`colDots.${dName} on ${sName}`, dot, bg, GRAPHIC]);
        }
    }

    // User-chosen label colors, tinted (utils/colorTint.ts).
    const fgShare = parseFloat(c.tintBase.fgAmount) / 100;
    const bgShare = parseFloat(c.tintBase.bgAmount) / 100;
    const userColors = [
        ...LABEL_COLORS,
        "#000000",
        "#ffffff",
        "#ff0000",
        "#0000ff",
        "#00ff00",
        "#ffff00",
    ];
    for (const color of userColors) {
        const fg = mixSrgb(color, c.tintBase.fg, fgShare);
        const bg = mixSrgb(color, c.tintBase.bg, bgShare);
        out.push([`label tint ${color}`, fg, bg, TEXT]);
    }

    return out;
}

describe.each(Object.entries(harborSchemes))(
    "Harbor %s scheme contrast",
    (scheme, colors) => {
        it.each(pairs(scheme as HarborScheme, colors))(
            "%s",
            (_label, fg, bg, min) => {
                expect(contrastRatio(fg, bg)).toBeGreaterThanOrEqual(min);
            },
        );
    },
);

describe("Harbor avatar colors", () => {
    it.each(harborAvatarColors)("white initials on %s", (bg) => {
        expect(contrastRatio("#ffffff", bg)).toBeGreaterThanOrEqual(TEXT);
    });
});
