/**
 * Small color helpers for the Harbor theme: oklch → sRGB conversion (so the
 * MUI palette can be derived from the oklch tokens instead of hand-kept hex
 * mirrors) and WCAG 2.1 contrast math (used by the token contrast audit).
 */

type Rgb = [number, number, number];

const OKLCH_RE =
    /^oklch\(\s*([\d.]+)(%?)\s+([\d.]+)\s+([\d.]+)\s*(?:\/\s*([\d.]+)(%?)\s*)?\)$/i;

function clamp01(value: number): number {
    return Math.min(1, Math.max(0, value));
}

function linearToSrgb(value: number): number {
    return value <= 0.0031308
        ? 12.92 * value
        : 1.055 * Math.pow(value, 1 / 2.4) - 0.055;
}

/** Parse `oklch(L% C H)` into gamma-encoded sRGB channels (0–1, clipped). */
export function oklchToRgb(color: string): Rgb {
    const match = OKLCH_RE.exec(color.trim());
    if (!match) {
        throw new Error(`Not an oklch() color: ${color}`);
    }
    const l = match[2] === "%" ? Number(match[1]) / 100 : Number(match[1]);
    const c = Number(match[3]);
    const h = (Number(match[4]) * Math.PI) / 180;
    const a = c * Math.cos(h);
    const b = c * Math.sin(h);

    const l_ = l + 0.3963377774 * a + 0.2158037573 * b;
    const m_ = l - 0.1055613458 * a - 0.0638541728 * b;
    const s_ = l - 0.0894841775 * a - 1.291485548 * b;
    const l3 = l_ ** 3;
    const m3 = m_ ** 3;
    const s3 = s_ ** 3;

    return [
        clamp01(
            linearToSrgb(
                4.0767416621 * l3 - 3.3077115913 * m3 + 0.2309699292 * s3,
            ),
        ),
        clamp01(
            linearToSrgb(
                -1.2684380046 * l3 + 2.6097574011 * m3 - 0.3413193965 * s3,
            ),
        ),
        clamp01(
            linearToSrgb(
                -0.0041960863 * l3 - 0.7034186147 * m3 + 1.707614701 * s3,
            ),
        ),
    ];
}

function toHexByte(value: number): string {
    return Math.round(value * 255)
        .toString(16)
        .padStart(2, "0");
}

/** `oklch(...)` → `#rrggbb`. */
export function oklchToHex(color: string): string {
    return `#${oklchToRgb(color).map(toHexByte).join("")}`;
}

/** Parse `#rgb`, `#rrggbb`, `rgb(r, g, b)` or `oklch(...)` into 0–1 sRGB. */
export function parseColor(color: string): Rgb {
    const value = color.trim();
    if (value.startsWith("oklch(")) return oklchToRgb(value);
    const rgbMatch = /^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)/i.exec(
        value,
    );
    if (rgbMatch) {
        return [
            Number(rgbMatch[1]) / 255,
            Number(rgbMatch[2]) / 255,
            Number(rgbMatch[3]) / 255,
        ];
    }
    let hex = value.replace(/^#/, "");
    if (hex.length === 3) {
        hex = hex
            .split("")
            .map((ch) => ch + ch)
            .join("");
    }
    return [
        parseInt(hex.slice(0, 2), 16) / 255,
        parseInt(hex.slice(2, 4), 16) / 255,
        parseInt(hex.slice(4, 6), 16) / 255,
    ];
}

function channelLuminance(value: number): number {
    return value <= 0.04045
        ? value / 12.92
        : Math.pow((value + 0.055) / 1.055, 2.4);
}

export function relativeLuminance(color: string): number {
    const [r, g, b] = parseColor(color).map(channelLuminance);
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** WCAG 2.1 contrast ratio between two opaque colors. */
export function contrastRatio(a: string, b: string): number {
    const la = relativeLuminance(a);
    const lb = relativeLuminance(b);
    const [hi, lo] = la > lb ? [la, lb] : [lb, la];
    return (hi + 0.05) / (lo + 0.05);
}

/** Any supported opaque color (`#hex`, `rgb()`, `oklch()`) → `#rrggbb`. */
export function toHex(color: string): string {
    return `#${parseColor(color).map(toHexByte).join("")}`;
}

/**
 * CSS `color-mix(in srgb, a p%, b)` for opaque colors — mirrors what the
 * browser does with the tint helpers in utils/colorTint.ts.
 */
export function mixSrgb(a: string, b: string, weightOfA: number): string {
    const ca = parseColor(a);
    const cb = parseColor(b);
    return toHex(
        `rgb(${ca.map((v, i) => (v * weightOfA + cb[i] * (1 - weightOfA)) * 255).join(", ")})`,
    );
}
