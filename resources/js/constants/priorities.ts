import { harbor } from "@/theme/harbor";

// Harbor priority tokens (CSS variables) — follow the active color scheme.
// See resources/js/theme/harbor.ts.
export const PRIORITY_COLORS: Record<string, string> = {
    urgent: harbor.priority.urgent,
    high: harbor.priority.high,
    medium: harbor.priority.medium,
    low: harbor.priority.low,
    none: "transparent",
};

export const PRIORITY_OPTIONS = [
    { value: "urgent", label: "Urgent", color: PRIORITY_COLORS.urgent },
    { value: "high", label: "High", color: PRIORITY_COLORS.high },
    { value: "medium", label: "Medium", color: PRIORITY_COLORS.medium },
    { value: "low", label: "Low", color: PRIORITY_COLORS.low },
    { value: "none", label: "None", color: harbor.priority.low },
] as const;
