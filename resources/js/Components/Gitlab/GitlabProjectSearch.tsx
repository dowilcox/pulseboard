import { useState, useCallback, useRef } from "react";
import axios from "axios";
import Autocomplete from "@mui/material/Autocomplete";
import CircularProgress from "@mui/material/CircularProgress";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";

interface GitlabSearchResult {
    id: number;
    name: string;
    path_with_namespace: string;
    web_url: string;
    default_branch: string;
}

interface Props {
    connectionId: string;
    teamSlug: string;
    onSelect: (project: GitlabSearchResult) => void;
}

export default function GitlabProjectSearch({
    connectionId,
    teamSlug,
    onSelect,
}: Props) {
    const [options, setOptions] = useState<GitlabSearchResult[]>([]);
    const [loading, setLoading] = useState(false);
    const [inputValue, setInputValue] = useState("");

    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    const search = useCallback(
        (query: string) => {
            if (debounceRef.current) clearTimeout(debounceRef.current);

            if (query.length < 2) {
                setOptions([]);
                return;
            }

            debounceRef.current = setTimeout(async () => {
                setLoading(true);
                try {
                    const { data } = await axios.get(
                        route("teams.gitlab-projects.search", teamSlug),
                        {
                            params: {
                                connection_id: connectionId,
                                q: query,
                            },
                        },
                    );
                    setOptions(data);
                } catch {
                    setOptions([]);
                } finally {
                    setLoading(false);
                }
            }, 400);
        },
        [connectionId, teamSlug],
    );

    return (
        <Autocomplete
            options={options}
            loading={loading}
            inputValue={inputValue}
            onInputChange={(_e, value) => {
                setInputValue(value);
                search(value);
            }}
            onChange={(_e, value) => {
                if (value) {
                    onSelect(value);
                    setInputValue("");
                    setOptions([]);
                }
            }}
            getOptionLabel={(option) => option.path_with_namespace}
            renderOption={({ key, ...props }, option) => (
                <li key={key} {...props}>
                    <div>
                        <Typography variant="body2" sx={{ fontWeight: 500 }}>
                            {option.name}
                        </Typography>
                        <Typography
                            variant="caption"
                            sx={{ color: "text.secondary" }}
                        >
                            {option.path_with_namespace}
                        </Typography>
                    </div>
                </li>
            )}
            renderInput={(params) => (
                <TextField
                    {...params}
                    label="Search GitLab projects"
                    placeholder="Type to search..."
                    slotProps={{
                        ...params.slotProps,
                        input: {
                            ...params.slotProps.input,
                            endAdornment: (
                                <>
                                    {loading && (
                                        <CircularProgress
                                            size={20}
                                            aria-label="Searching projects"
                                        />
                                    )}
                                    {params.slotProps.input.endAdornment}
                                </>
                            ),
                        },
                    }}
                />
            )}
            noOptionsText={
                inputValue.length < 2
                    ? "Type at least 2 characters"
                    : "No projects found"
            }
            isOptionEqualToValue={(option, value) => option.id === value.id}
            filterOptions={(x) => x}
        />
    );
}
