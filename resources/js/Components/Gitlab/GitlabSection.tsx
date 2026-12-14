import { useState } from "react";
import type { GitlabProject, Task, TaskGitlabRef } from "@/types";
import axios from "axios";
import { router } from "@inertiajs/react";
import AccountTreeIcon from "@mui/icons-material/AccountTree";
import ClearIcon from "@mui/icons-material/Clear";
import DeleteIcon from "@mui/icons-material/Delete";
import MergeTypeIcon from "@mui/icons-material/MergeType";
import OpenInNewIcon from "@mui/icons-material/OpenInNew";
import Alert from "@mui/material/Alert";
import Autocomplete from "@mui/material/Autocomplete";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import CircularProgress from "@mui/material/CircularProgress";
import Divider from "@mui/material/Divider";
import IconButton from "@mui/material/IconButton";
import Link from "@mui/material/Link";
import List from "@mui/material/List";
import ListItem from "@mui/material/ListItem";
import ListItemIcon from "@mui/material/ListItemIcon";
import ListItemText from "@mui/material/ListItemText";
import TextField from "@mui/material/TextField";
import Tooltip from "@mui/material/Tooltip";
import Typography from "@mui/material/Typography";
import PipelineBadge from "./PipelineBadge";

interface Props {
    task: Task;
    teamSlug: string;
    boardSlug: string;
    gitlabProjects: GitlabProject[];
    onProjectChanged?: (project: GitlabProject | null) => void;
    onRefCreated?: (ref: TaskGitlabRef) => void;
    onRefRemoved?: (refId: string) => void;
}

export default function GitlabSection({
    task,
    teamSlug,
    boardSlug,
    gitlabProjects,
    onProjectChanged,
    onRefCreated,
    onRefRemoved,
}: Props) {
    const [settingProject, setSettingProject] = useState(false);
    const [creating, setCreating] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const refs = task.gitlab_refs ?? [];
    const branches = refs.filter((r) => r.ref_type === "branch");
    const mergeRequests = refs.filter((r) => r.ref_type === "merge_request");
    const hasBranch = branches.length > 0;
    const hasOpenMr = mergeRequests.some(
        (r) => r.state === "opened" || r.state === "locked",
    );

    const selectedProject =
        task.gitlab_project ??
        gitlabProjects.find((p) => p.id === task.gitlab_project_id) ??
        null;

    const handleSetProject = async (project: GitlabProject | null) => {
        setSettingProject(true);
        setError(null);

        try {
            await axios.put(
                route("tasks.gitlab.set-project", [
                    teamSlug,
                    boardSlug,
                    task.slug,
                ]),
                { gitlab_project_id: project?.id ?? null },
            );
            if (onProjectChanged) {
                onProjectChanged(project);
            } else {
                router.reload();
            }
        } catch (e) {
            if (axios.isAxiosError(e) && e.response) {
                setError(e.response.data?.message ?? "Failed to set project");
            } else {
                setError("Network error");
            }
        } finally {
            setSettingProject(false);
        }
    };

    const handleCreate = async (type: "branch" | "merge_request") => {
        if (!selectedProject) return;

        setCreating(true);
        setError(null);

        const routeName =
            type === "branch"
                ? "tasks.gitlab.branch"
                : "tasks.gitlab.merge-request";

        try {
            const { data: ref } = await axios.post(
                route(routeName, [teamSlug, boardSlug, task.slug]),
                {},
            );
            if (onRefCreated) {
                onRefCreated(ref);
            } else {
                router.reload();
            }
        } catch (e) {
            if (axios.isAxiosError(e) && e.response) {
                setError(e.response.data?.error ?? "Failed to create");
            } else {
                setError("Network error");
            }
        } finally {
            setCreating(false);
        }
    };

    const handleRemoveRef = async (refId: string) => {
        try {
            await axios.delete(
                route("tasks.gitlab.destroy", [
                    teamSlug,
                    boardSlug,
                    task.slug,
                    refId,
                ]),
            );
            if (onRefRemoved) {
                onRefRemoved(refId);
            } else {
                router.reload();
            }
        } catch {
            // Silently fail
        }
    };

    if (gitlabProjects.length === 0) return null;

    return (
        <Box>
            <Typography
                variant="subtitle2"
                sx={{ fontWeight: 600, mb: 1 }}
            >
                GitLab
            </Typography>

            {error && (
                <Alert
                    severity="error"
                    sx={{ mb: 1 }}
                    onClose={() => setError(null)}
                >
                    {error}
                </Alert>
            )}

            {/* Project Selector */}
            <Box sx={{ mb: 1.5 }}>
                <Typography
                    variant="caption"
                    sx={{ color: "text.secondary", fontWeight: 600 }}
                >
                    Project
                </Typography>
                <Autocomplete
                    size="small"
                    options={gitlabProjects}
                    value={selectedProject}
                    onChange={(_e, newValue) => handleSetProject(newValue)}
                    getOptionLabel={(option) => option.path_with_namespace}
                    isOptionEqualToValue={(option, value) =>
                        option.id === value.id
                    }
                    loading={settingProject}
                    clearIcon={<ClearIcon fontSize="small" />}
                    renderOption={(props, option) => (
                        <li {...props} key={option.id}>
                            <Box>
                                <Typography variant="body2">
                                    {option.name}
                                </Typography>
                                <Typography
                                    variant="caption"
                                    sx={{ color: "text.secondary" }}
                                >
                                    {option.path_with_namespace}
                                </Typography>
                            </Box>
                        </li>
                    )}
                    renderInput={(params) => (
                        <TextField
                            {...params}
                            placeholder="Select a project..."
                            slotProps={{
                                ...params.slotProps,
                                input: {
                                    ...params.slotProps.input,
                                    endAdornment: (
                                        <>
                                            {settingProject && (
                                                <CircularProgress
                                                    size={16}
                                                    sx={{ mr: 1 }}
                                                />
                                            )}
                                            {params.slotProps.input.endAdornment}
                                        </>
                                    ),
                                },
                            }}
                        />
                    )}
                />
            </Box>

            {/* Actions & Refs (shown when a project is selected) */}
            {selectedProject && (
                <>
                    {/* Action Buttons */}
                    <Box
                        sx={{
                            display: "flex",
                            gap: 1,
                            mb: 1.5,
                        }}
                    >
                        <Tooltip
                            title={
                                hasBranch
                                    ? "A branch already exists for this task"
                                    : ""
                            }
                        >
                            <span style={{ flex: 1 }}>
                                <Button
                                    size="small"
                                    variant="outlined"
                                    fullWidth
                                    startIcon={
                                        creating ? (
                                            <CircularProgress size={14} />
                                        ) : (
                                            <AccountTreeIcon
                                                sx={{ fontSize: 16 }}
                                            />
                                        )
                                    }
                                    onClick={() => handleCreate("branch")}
                                    disabled={creating || hasBranch}
                                    sx={{ textTransform: "none" }}
                                >
                                    Create Branch
                                </Button>
                            </span>
                        </Tooltip>
                        <Tooltip
                            title={
                                hasOpenMr
                                    ? "An open merge request already exists"
                                    : ""
                            }
                        >
                            <span style={{ flex: 1 }}>
                                <Button
                                    size="small"
                                    variant="outlined"
                                    fullWidth
                                    startIcon={
                                        creating ? (
                                            <CircularProgress size={14} />
                                        ) : (
                                            <MergeTypeIcon
                                                sx={{ fontSize: 16 }}
                                            />
                                        )
                                    }
                                    onClick={() =>
                                        handleCreate("merge_request")
                                    }
                                    disabled={creating || hasOpenMr}
                                    sx={{ textTransform: "none" }}
                                >
                                    Create MR
                                </Button>
                            </span>
                        </Tooltip>
                    </Box>

                    {/* Existing Refs */}
                    {refs.length > 0 && (
                        <List dense disablePadding>
                            {mergeRequests.map((ref) => (
                                <ListItem
                                    key={ref.id}
                                    disableGutters
                                    secondaryAction={
                                        <Tooltip title="Remove">
                                            <IconButton
                                                edge="end"
                                                size="small"
                                                onClick={() =>
                                                    handleRemoveRef(ref.id)
                                                }
                                            >
                                                <DeleteIcon fontSize="small" />
                                            </IconButton>
                                        </Tooltip>
                                    }
                                >
                                    <ListItemIcon sx={{ minWidth: 32 }}>
                                        <MergeTypeIcon
                                            fontSize="small"
                                            color="info"
                                        />
                                    </ListItemIcon>
                                    <ListItemText
                                        primary={
                                            <Box
                                                sx={{
                                                    display: "flex",
                                                    alignItems: "center",
                                                    gap: 1,
                                                }}
                                            >
                                                <Link
                                                    href={ref.url}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    variant="body2"
                                                    underline="hover"
                                                    sx={{
                                                        display: "flex",
                                                        alignItems: "center",
                                                        gap: 0.5,
                                                    }}
                                                >
                                                    !{ref.gitlab_iid}{" "}
                                                    {ref.title}
                                                    <OpenInNewIcon
                                                        sx={{ fontSize: 14 }}
                                                    />
                                                </Link>
                                                <PipelineBadge
                                                    status={ref.pipeline_status}
                                                />
                                            </Box>
                                        }
                                        secondary={
                                            <Typography
                                                variant="caption"
                                                sx={{ color: "text.secondary" }}
                                            >
                                                {ref.state} · {ref.author}
                                            </Typography>
                                        }
                                    />
                                </ListItem>
                            ))}

                            {branches.length > 0 &&
                                mergeRequests.length > 0 && (
                                    <Divider sx={{ my: 0.5 }} />
                                )}

                            {branches.map((ref) => (
                                <ListItem
                                    key={ref.id}
                                    disableGutters
                                    secondaryAction={
                                        <Tooltip title="Remove">
                                            <IconButton
                                                edge="end"
                                                size="small"
                                                onClick={() =>
                                                    handleRemoveRef(ref.id)
                                                }
                                            >
                                                <DeleteIcon fontSize="small" />
                                            </IconButton>
                                        </Tooltip>
                                    }
                                >
                                    <ListItemIcon sx={{ minWidth: 32 }}>
                                        <AccountTreeIcon
                                            fontSize="small"
                                            color="action"
                                        />
                                    </ListItemIcon>
                                    <ListItemText
                                        primary={
                                            <Link
                                                href={ref.url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                variant="body2"
                                                underline="hover"
                                                sx={{
                                                    display: "flex",
                                                    alignItems: "center",
                                                    gap: 0.5,
                                                }}
                                            >
                                                {ref.gitlab_ref}
                                                <OpenInNewIcon
                                                    sx={{ fontSize: 14 }}
                                                />
                                            </Link>
                                        }
                                    />
                                </ListItem>
                            ))}
                        </List>
                    )}
                </>
            )}
        </Box>
    );
}
