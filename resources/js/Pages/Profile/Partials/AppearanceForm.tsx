import { harbor, harborDark, harborLight, type HarborColors } from "@/theme/harbor";
import { useColorMode } from "@/theme/useColorMode";
import type { ColorMode } from "@/types";
import Box from "@mui/material/Box";
import FormControlLabel from "@mui/material/FormControlLabel";
import Radio from "@mui/material/Radio";
import RadioGroup from "@mui/material/RadioGroup";
import Typography from "@mui/material/Typography";

const OPTIONS: { value: ColorMode; label: string; hint: string }[] = [
    { value: "dark", label: "Dark", hint: "Default" },
    { value: "light", label: "Light", hint: "Bright canvas" },
    { value: "system", label: "System", hint: "Match your device" },
];

/** Miniature board in a scheme's own colors (decorative). */
function SchemePreview({ colors }: { colors: HarborColors }) {
    return (
        <Box
            sx={{
                display: "flex",
                gap: 0.75,
                p: 1,
                height: 64,
                bgcolor: colors.canvas,
                borderRadius: `${harbor.radius.tile}px`,
                flex: 1,
            }}
        >
            {[0, 1].map((col) => (
                <Box
                    key={col}
                    sx={{
                        flex: 1,
                        bgcolor: colors.well,
                        borderRadius: "8px",
                        p: 0.5,
                        display: "flex",
                        flexDirection: "column",
                        gap: 0.5,
                    }}
                >
                    <Box
                        sx={{
                            height: 18,
                            bgcolor: colors.card,
                            borderRadius: "5px",
                            display: "flex",
                            alignItems: "center",
                            px: 0.5,
                        }}
                    >
                        <Box
                            sx={{
                                height: 4,
                                width: col ? "50%" : "70%",
                                borderRadius: 2,
                                bgcolor: col ? colors.secondary : colors.accent,
                            }}
                        />
                    </Box>
                    {col === 0 && (
                        <Box
                            sx={{
                                height: 12,
                                bgcolor: colors.card,
                                borderRadius: "5px",
                            }}
                        />
                    )}
                </Box>
            ))}
        </Box>
    );
}

function Preview({ mode }: { mode: ColorMode }) {
    if (mode === "system") {
        return (
            <Box sx={{ display: "flex", gap: 0.5, width: "100%" }}>
                <SchemePreview colors={harborLight} />
                <SchemePreview colors={harborDark} />
            </Box>
        );
    }
    return (
        <SchemePreview colors={mode === "light" ? harborLight : harborDark} />
    );
}

export default function AppearanceForm() {
    const { mode, setColorMode } = useColorMode();

    return (
        <Box component="section" aria-labelledby="appearance-heading">
            <Typography
                id="appearance-heading"
                variant="h6"
                component="h2"
                gutterBottom
            >
                Appearance
            </Typography>
            <Typography
                id="appearance-description"
                variant="body2"
                color="text.secondary"
                sx={{ mb: 3 }}
            >
                Choose how PulseBoard looks. Your choice is saved to your
                account and applies on every device.
            </Typography>

            <RadioGroup
                aria-labelledby="appearance-heading"
                aria-describedby="appearance-description"
                value={mode}
                onChange={(e) => setColorMode(e.target.value as ColorMode)}
                sx={{
                    display: "grid",
                    gridTemplateColumns: {
                        xs: "1fr",
                        sm: "repeat(3, minmax(0, 1fr))",
                    },
                    gap: 2,
                }}
            >
                {OPTIONS.map((option) => {
                    const selected = mode === option.value;
                    return (
                        <FormControlLabel
                            key={option.value}
                            value={option.value}
                            control={<Radio size="small" />}
                            labelPlacement="bottom"
                            label={
                                <Box sx={{ width: "100%" }}>
                                    <Box aria-hidden sx={{ mb: 1.25 }}>
                                        <Preview mode={option.value} />
                                    </Box>
                                    <Typography sx={{ fontWeight: 700 }}>
                                        {option.label}
                                    </Typography>
                                    <Typography
                                        variant="body2"
                                        sx={{ color: harbor.sub }}
                                    >
                                        {option.hint}
                                    </Typography>
                                </Box>
                            }
                            sx={{
                                m: 0,
                                p: 1.5,
                                pt: 1,
                                alignItems: "flex-start",
                                flexDirection: "column-reverse",
                                borderRadius: `${harbor.radius.card}px`,
                                border: "1.5px solid",
                                borderColor: selected
                                    ? harbor.accent
                                    : harbor.inputBorder,
                                bgcolor: selected
                                    ? harbor.selected
                                    : "transparent",
                                "& .MuiFormControlLabel-label": {
                                    width: "100%",
                                },
                                "& .MuiRadio-root": { ml: -0.75, mt: 0.5 },
                                "&:has(:focus-visible)": {
                                    outline: `2px solid ${harbor.accent}`,
                                    outlineOffset: 2,
                                },
                            }}
                        />
                    );
                })}
            </RadioGroup>
        </Box>
    );
}
