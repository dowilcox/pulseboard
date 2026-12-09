import { useCallback } from "react";
import { router, usePage } from "@inertiajs/react";
import { useColorScheme } from "@mui/material/styles";
import type { ColorMode, PageProps } from "@/types";
import { DEFAULT_COLOR_MODE } from "@/theme";

/**
 * The user's color mode ("light" | "dark" | "system") and a setter that
 * applies it immediately and, when signed in, saves it to their profile so
 * it follows them to other devices (the blade boot script reads it before
 * first paint).
 */
export function useColorMode(): {
    mode: ColorMode;
    resolvedMode: "light" | "dark";
    setColorMode: (mode: ColorMode) => void;
} {
    const { mode, systemMode, setMode } = useColorScheme();
    const { auth } = usePage<PageProps>().props;
    const signedIn = Boolean(auth?.user);

    const current: ColorMode = mode ?? DEFAULT_COLOR_MODE;
    const resolvedMode =
        current === "system" ? (systemMode ?? "dark") : current;

    const setColorMode = useCallback(
        (next: ColorMode) => {
            setMode(next);
            if (!signedIn) return;
            router.patch(
                route("profile.ui-preferences.update"),
                { theme_preference: next },
                { preserveScroll: true, preserveState: true, only: ["auth"] },
            );
        },
        [setMode, signedIn],
    );

    return { mode: current, resolvedMode, setColorMode };
}
