import { harbor } from "@/theme/harbor";

const HEX_RE = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i;

/**
 * Tinted pill colors for a user-chosen color (labels, custom-field
 * options): text and background of the same hue, mixed toward the current
 * color scheme's tint bases — dark text on a pale pill in light mode, light
 * text on a deep pill in dark mode. The mix happens in CSS, so the pill
 * follows a scheme switch without re-rendering.
 *
 * Contrast for the label palette is audited in harbor.contrast.test.ts.
 */
export function colorTint(color: string | null | undefined): {
    fg: string;
    bg: string;
} {
    const value = (color ?? "").trim();
    if (!HEX_RE.test(value)) {
        return { fg: harbor.ink, bg: harbor.track };
    }
    const hex = value.startsWith("#") ? value : `#${value}`;
    return {
        fg: `color-mix(in srgb, ${hex} ${harbor.tintBase.fgAmount}, ${harbor.tintBase.fg})`,
        bg: `color-mix(in srgb, ${hex} ${harbor.tintBase.bgAmount}, ${harbor.tintBase.bg})`,
    };
}
