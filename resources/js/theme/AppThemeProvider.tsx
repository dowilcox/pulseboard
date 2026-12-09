import type { ReactNode } from "react";
import { ThemeProvider } from "@mui/material/styles";
import {
    COLOR_MODE_STORAGE_KEY,
    DEFAULT_COLOR_MODE,
    harborTheme,
} from "@/theme";

export function AppThemeProvider({ children }: { children: ReactNode }) {
    return (
        <ThemeProvider
            theme={harborTheme}
            defaultMode={DEFAULT_COLOR_MODE}
            modeStorageKey={COLOR_MODE_STORAGE_KEY}
            disableTransitionOnChange
        >
            {children}
        </ThemeProvider>
    );
}
