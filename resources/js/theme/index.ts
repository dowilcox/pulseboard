import {
    createTheme,
    type ColorSystemOptions,
} from "@mui/material/styles";
import { toHex } from "./color";
import {
    harbor,
    harborCssVars,
    harborDark,
    harborLight,
    type HarborColors,
} from "./harbor";

/**
 * Harbor theme — blue-slate canvas, shadow-lifted cards, indigo accent with
 * copper warmth. Two color schemes (dark is the default) share one theme:
 * MUI emits its palette as CSS variables per scheme, and the Harbor tokens
 * (`var(--hb-…)`, see ./harbor.ts) are declared alongside them, so the whole
 * UI follows the `data-color-scheme` attribute on <html>.
 */

/** Attribute on <html> that selects the scheme (read by the blade boot script). */
export const COLOR_SCHEME_ATTRIBUTE = "data-color-scheme";
/** localStorage key holding the user's mode: "light" | "dark" | "system". */
export const COLOR_MODE_STORAGE_KEY = "pulseboard-color-mode";
export const DEFAULT_COLOR_MODE = "dark" as const;

function palette(
    c: HarborColors,
    mode: "light" | "dark",
): ColorSystemOptions["palette"] {
    return {
        mode,
        primary: {
            main: toHex(c.accent),
            dark: toHex(c.accentDark),
            contrastText: toHex(c.onAccent),
        },
        secondary: {
            main: toHex(c.secondary),
            contrastText: toHex(mode === "light" ? c.onAccent : c.onDanger),
        },
        success: {
            main: toHex(c.success),
            dark: toHex(c.successText),
            contrastText: toHex(c.onSuccess),
        },
        warning: {
            main: toHex(c.secondary),
            contrastText: toHex(mode === "light" ? c.onAccent : c.onDanger),
        },
        error: {
            main: toHex(c.danger),
            dark: toHex(c.dangerText),
            contrastText: toHex(c.onDanger),
        },
        info: {
            main: toHex(c.accent),
            dark: toHex(c.accentDark),
            contrastText: toHex(c.onAccent),
        },
        background: {
            default: toHex(c.canvas),
            paper: toHex(c.card),
        },
        text: {
            primary: toHex(c.ink),
            secondary: toHex(c.sub),
            // MUI's default disabled grey is ~2.7:1 on cards; completed
            // subtasks and other de-emphasised content still need to be read.
            disabled: toHex(c.disabledText),
        },
        divider: toHex(c.cardBorder),
        // The app bar sits on the canvas in both schemes (MUI's dark default
        // would lift it to the paper color).
        AppBar: {
            defaultBg: toHex(c.canvas),
            darkBg: toHex(c.canvas),
            darkColor: toHex(c.ink),
        },
        action:
            mode === "light"
                ? {
                      hover: "rgba(34, 41, 53, 0.05)",
                      selected: "rgba(57, 89, 166, 0.12)",
                      focus: "rgba(57, 89, 166, 0.18)",
                      disabled: "rgba(77, 86, 98, 0.38)",
                      disabledBackground: "rgba(77, 86, 98, 0.12)",
                  }
                : {
                      hover: "rgba(255, 255, 255, 0.06)",
                      selected: "rgba(150, 170, 240, 0.16)",
                      focus: "rgba(150, 170, 240, 0.22)",
                      disabled: "rgba(200, 210, 225, 0.4)",
                      disabledBackground: "rgba(200, 210, 225, 0.12)",
                  },
    };
}

export const harborTheme = createTheme({
    cssVariables: {
        colorSchemeSelector: COLOR_SCHEME_ATTRIBUTE,
    },
    defaultColorScheme: "dark",
    colorSchemes: {
        light: { palette: palette(harborLight, "light") },
        dark: { palette: palette(harborDark, "dark") },
    },
    typography: {
        fontFamily: harbor.bodyFont,
        h1: { fontFamily: harbor.headingFont, fontWeight: 800 },
        h2: { fontFamily: harbor.headingFont, fontWeight: 800 },
        h3: { fontFamily: harbor.headingFont, fontWeight: 800 },
        h4: {
            fontFamily: harbor.headingFont,
            fontWeight: 800,
            letterSpacing: "-0.01em",
        },
        h5: {
            fontFamily: harbor.headingFont,
            fontWeight: 800,
            letterSpacing: "-0.01em",
        },
        h6: {
            fontFamily: harbor.headingFont,
            fontWeight: 700,
            letterSpacing: "-0.01em",
        },
        subtitle1: { fontWeight: 600 },
        subtitle2: { fontWeight: 700 },
        button: { fontWeight: 700 },
    },
    shape: {
        borderRadius: 12,
    },
    components: {
        MuiCssBaseline: {
            styleOverrides: {
                // Harbor tokens: dark on :root (the default scheme), light
                // when <html data-color-scheme="light">.
                [`:root, [${COLOR_SCHEME_ATTRIBUTE}="dark"]`]: {
                    ...harborCssVars(harborDark),
                    colorScheme: "dark",
                },
                [`[${COLOR_SCHEME_ATTRIBUTE}="light"]`]: {
                    ...harborCssVars(harborLight),
                    colorScheme: "light",
                },
                body: {
                    background: harbor.canvas,
                    color: harbor.ink,
                },
                "*": {
                    scrollbarColor: `${harbor.scrollbar} transparent`,
                },
                "::selection": {
                    backgroundColor: harbor.selected,
                },
                "*:focus-visible": {
                    outline: `2px solid ${harbor.accent}`,
                    outlineOffset: 2,
                },
            },
        },
        // MUI's ButtonBase removes the outline and relies on a faint ripple
        // for keyboard focus; give every button/icon button the same 2px
        // ring as other focusable elements (WCAG 2.4.7). Components that
        // need an inset ring override this in their own sx.
        MuiButtonBase: {
            styleOverrides: {
                root: {
                    "&.Mui-focusVisible": {
                        outline: `2px solid ${harbor.accent}`,
                        outlineOffset: 2,
                    },
                },
            },
        },
        MuiButton: {
            defaultProps: {
                disableElevation: true,
            },
            styleOverrides: {
                root: {
                    textTransform: "none",
                    borderRadius: harbor.radius.control,
                    fontWeight: 700,
                    variants: [
                        {
                            props: { variant: "outlined", color: "primary" },
                            style: {
                                borderWidth: 1.5,
                                "&:hover": {
                                    borderWidth: 1.5,
                                },
                            },
                        },
                    ],
                },
            },
        },
        MuiPaper: {
            styleOverrides: {
                root: {
                    backgroundImage: "none",
                    backgroundColor: harbor.card,
                },
                rounded: {
                    borderRadius: harbor.radius.panel,
                },
                elevation1: {
                    boxShadow: harbor.cardShadow,
                },
                elevation2: {
                    boxShadow: harbor.cardShadow,
                },
                elevation3: {
                    boxShadow: harbor.cardShadowHover,
                },
            },
        },
        MuiCard: {
            styleOverrides: {
                root: {
                    borderRadius: harbor.radius.panel,
                    boxShadow: harbor.cardShadow,
                },
            },
        },
        MuiDialog: {
            styleOverrides: {
                paper: {
                    borderRadius: harbor.radius.panel,
                },
            },
        },
        MuiChip: {
            styleOverrides: {
                root: {
                    fontWeight: 700,
                    borderRadius: harbor.radius.pill,
                },
                sizeSmall: {
                    height: 22,
                    fontSize: 11,
                },
            },
        },
        MuiToggleButton: {
            styleOverrides: {
                sizeSmall: {
                    padding: "4px 10px",
                },
            },
        },
        MuiAppBar: {
            styleOverrides: {
                root: {
                    backgroundImage: "none",
                    backgroundColor: harbor.canvas,
                    color: harbor.ink,
                    borderColor: "transparent",
                },
            },
        },
        MuiDrawer: {
            styleOverrides: {
                paper: {
                    backgroundColor: harbor.canvas,
                    backgroundImage: "none",
                    borderRight: "none",
                },
            },
        },
        MuiOutlinedInput: {
            styleOverrides: {
                root: {
                    backgroundColor: harbor.countBg,
                    borderRadius: harbor.radius.control,
                    // Filled fields are only ~1.2:1 against cards, so the
                    // outline carries the 3:1 boundary contrast.
                    "& .MuiOutlinedInput-notchedOutline": {
                        borderColor: harbor.inputBorder,
                    },
                    "&:hover .MuiOutlinedInput-notchedOutline": {
                        borderColor: harbor.faint,
                    },
                    "&.Mui-focused .MuiOutlinedInput-notchedOutline": {
                        borderColor: harbor.accent,
                        borderWidth: 2,
                    },
                },
            },
        },
        MuiInputLabel: {
            styleOverrides: {
                root: {
                    "&.Mui-focused": {
                        color: harbor.accent,
                    },
                },
            },
        },
        MuiSelect: {
            styleOverrides: {
                root: {
                    borderRadius: harbor.radius.control,
                },
            },
        },
        MuiTableHead: {
            styleOverrides: {
                root: {
                    "& .MuiTableCell-head": {
                        fontWeight: 700,
                        fontSize: "0.6875rem",
                        letterSpacing: "0.06em",
                        textTransform: "uppercase",
                        color: harbor.faint,
                    },
                },
            },
        },
        MuiTableCell: {
            styleOverrides: {
                root: {
                    borderColor: harbor.cardBorder,
                },
            },
        },
        MuiLink: {
            styleOverrides: {
                root: {
                    color: harbor.accent,
                    fontWeight: 600,
                },
            },
        },
        MuiTooltip: {
            styleOverrides: {
                tooltip: {
                    backgroundColor: harbor.ink,
                    color: harbor.card,
                    fontWeight: 600,
                },
            },
        },
        MuiPopover: {
            styleOverrides: {
                paper: {
                    boxShadow: harbor.cardShadowHover,
                },
            },
        },
        MuiMenu: {
            styleOverrides: {
                paper: {
                    boxShadow: harbor.cardShadowHover,
                    borderRadius: harbor.radius.card,
                },
            },
        },
        MuiLinearProgress: {
            styleOverrides: {
                root: {
                    backgroundColor: harbor.track,
                    borderRadius: 3,
                    height: 6,
                },
                bar: {
                    borderRadius: 3,
                },
            },
        },
        MuiBackdrop: {
            styleOverrides: {
                root: {
                    "&:not(.MuiBackdrop-invisible)": {
                        backgroundColor: harbor.backdrop,
                    },
                },
            },
        },
        MuiAvatar: {
            styleOverrides: {
                root: {
                    fontWeight: 700,
                },
            },
        },
    },
});
