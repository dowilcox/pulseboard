import type { Label, Task } from "@/types";
import { colorTint } from "@/utils/colorTint";
import { updateTaskLabels } from "@/utils/taskActions";
import Autocomplete from "@mui/material/Autocomplete";
import Box from "@mui/material/Box";
import Chip from "@mui/material/Chip";
import TextField from "@mui/material/TextField";

interface Props {
    task: Task;
    labels: Label[];
    teamSlug: string;
    boardSlug: string;
}

export default function LabelSelector({
    task,
    labels,
    teamSlug,
    boardSlug,
}: Props) {
    const currentLabels = task.labels ?? [];

    const handleChange = (_: unknown, newValue: Label[]) => {
        updateTaskLabels(
            teamSlug,
            boardSlug,
            task,
            newValue.map((l) => l.id),
        );
    };

    return (
        <Autocomplete
            multiple
            options={labels}
            value={currentLabels}
            onChange={handleChange}
            getOptionLabel={(option) => option.name}
            isOptionEqualToValue={(option, value) => option.id === value.id}
            slotProps={{
                popupIndicator: { "aria-label": "Open label options" },
            }}
            renderInput={(params) => (
                <TextField
                    {...params}
                    size="small"
                    placeholder="Add labels..."
                    slotProps={{
                        ...params.slotProps,
                        htmlInput: {
                            ...params.slotProps.htmlInput,
                            "aria-label": "Add labels",
                        },
                    }}
                />
            )}
            renderOption={(props, option) => (
                <Box
                    component="li"
                    {...props}
                    key={option.id}
                    sx={{ display: "flex", alignItems: "center", gap: 1 }}
                >
                    <Box
                        sx={{
                            width: 14,
                            height: 14,
                            borderRadius: "50%",
                            bgcolor: option.color,
                            flexShrink: 0,
                        }}
                    />
                    {option.name}
                </Box>
            )}
            renderValue={(value, getItemProps) =>
                value.map((label, index) => {
                    const { key, ...rest } = getItemProps({ index });
                    return (
                        <Chip
                            key={key}
                            {...rest}
                            label={label.name}
                            size="small"
                            sx={{
                                fontWeight: 600,
                                bgcolor: colorTint(label.color).bg,
                                color: colorTint(label.color).fg,
                                "& .MuiChip-deleteIcon": {
                                    color: colorTint(label.color).fg,
                                    "&:hover": {
                                        color: colorTint(label.color).fg,
                                    },
                                },
                            }}
                        />
                    );
                })
            }
        />
    );
}
