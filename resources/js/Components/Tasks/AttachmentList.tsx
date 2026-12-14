import ConfirmDialog from "@/Components/Common/ConfirmDialog";
import { harbor } from "@/theme/harbor";
import type { Attachment } from "@/types";
import { router } from "@inertiajs/react";
import CloudUploadIcon from "@mui/icons-material/CloudUpload";
import DeleteIcon from "@mui/icons-material/Delete";
import DownloadIcon from "@mui/icons-material/Download";
import InsertDriveFileIcon from "@mui/icons-material/InsertDriveFile";
import Box from "@mui/material/Box";
import IconButton from "@mui/material/IconButton";
import LinearProgress from "@mui/material/LinearProgress";
import List from "@mui/material/List";
import ListItem from "@mui/material/ListItem";
import ListItemIcon from "@mui/material/ListItemIcon";
import ListItemText from "@mui/material/ListItemText";
import Link from "@mui/material/Link";
import Tooltip from "@mui/material/Tooltip";
import Typography from "@mui/material/Typography";
import Alert from "@mui/material/Alert";
import axios, { AxiosError } from "axios";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import Lightbox from "yet-another-react-lightbox";
import Zoom from "yet-another-react-lightbox/plugins/zoom";
import Thumbnails from "yet-another-react-lightbox/plugins/thumbnails";
import "yet-another-react-lightbox/styles.css";
import "yet-another-react-lightbox/plugins/thumbnails.css";

interface Props {
    attachments: Attachment[];
    teamSlug: string;
    boardSlug: string;
    taskId: string;
    /** Open the file picker as soon as the list mounts ("+ Attach file"). */
    openPickerOnMount?: boolean;
}

function formatFileSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function isImage(mimeType: string): boolean {
    return mimeType.startsWith("image/");
}

export default function AttachmentList({
    attachments,
    teamSlug,
    boardSlug,
    taskId,
    openPickerOnMount = false,
}: Props) {
    const fileInputRef = useRef<HTMLInputElement>(null);

    // Still within the click's user activation, so the picker may open.
    useEffect(() => {
        if (openPickerOnMount) fileInputRef.current?.click();
        // eslint-disable-next-line react-hooks/exhaustive-deps -- mount only
    }, []);
    const [uploading, setUploading] = useState(false);
    const [uploadProgress, setUploadProgress] = useState(0);
    const [uploadError, setUploadError] = useState<string | null>(null);
    const [dragOver, setDragOver] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<Attachment | null>(null);
    const [lightboxIndex, setLightboxIndex] = useState(-1);

    const imageAttachments = useMemo(
        () => attachments.filter((a) => isImage(a.mime_type)),
        [attachments],
    );
    const fileAttachments = useMemo(
        () => attachments.filter((a) => !isImage(a.mime_type)),
        [attachments],
    );

    const lightboxSlides = useMemo(
        () =>
            imageAttachments.map((a) => ({
                src: route("attachments.download", [
                    teamSlug,
                    boardSlug,
                    taskId,
                    a.id,
                ]),
                alt: a.filename,
                title: a.filename,
            })),
        [imageAttachments, teamSlug, boardSlug, taskId],
    );

    const uploadFiles = useCallback(
        async (files: FileList | File[]) => {
            setUploading(true);
            setUploadProgress(0);
            setUploadError(null);
            const fileArray = Array.from(files);
            const totalFiles = fileArray.length;
            let completedFiles = 0;
            const errors: string[] = [];

            for (const file of fileArray) {
                const formData = new FormData();
                formData.append("file", file);

                try {
                    await axios.post(
                        route("attachments.store", [
                            teamSlug,
                            boardSlug,
                            taskId,
                        ]),
                        formData,
                        {
                            headers: { "Content-Type": "multipart/form-data" },
                            onUploadProgress: (progressEvent) => {
                                const fileProgress =
                                    progressEvent.loaded /
                                    (progressEvent.total ??
                                        progressEvent.loaded);
                                const overall =
                                    ((completedFiles + fileProgress) /
                                        totalFiles) *
                                    100;
                                setUploadProgress(Math.round(overall));
                            },
                        },
                    );
                    completedFiles++;
                } catch (err) {
                    completedFiles++;
                    if (err instanceof AxiosError && err.response) {
                        const data = err.response.data;
                        const validationErrors =
                            data?.errors?.file ??
                            Object.values(data?.errors ?? {}).flat();
                        if (validationErrors.length > 0) {
                            errors.push(
                                `${file.name}: ${(validationErrors as string[]).join(", ")}`,
                            );
                        } else if (err.response.status === 413) {
                            errors.push(
                                `${file.name}: File is too large. Maximum upload size is 15MB.`,
                            );
                        } else {
                            errors.push(
                                `${file.name}: Upload failed (${err.response.status}).`,
                            );
                        }
                    } else {
                        errors.push(
                            `${file.name}: Upload failed. Check your connection and try again.`,
                        );
                    }
                }
            }

            if (errors.length > 0) {
                setUploadError(errors.join("\n"));
            }

            setUploading(false);
            setUploadProgress(0);
            router.reload();
        },
        [teamSlug, boardSlug, taskId],
    );

    const handleFileSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
        const files = e.target.files;
        if (files && files.length > 0) uploadFiles(files);
        e.target.value = "";
    };

    const handleDrop = (e: React.DragEvent) => {
        e.preventDefault();
        setDragOver(false);
        const files = e.dataTransfer.files;
        if (files.length > 0) uploadFiles(files);
    };

    const handleDownload = (attachment: Attachment) => {
        window.open(
            route("attachments.download", [
                teamSlug,
                boardSlug,
                taskId,
                attachment.id,
            ]),
            "_blank",
        );
    };

    const handleDeleteConfirm = () => {
        if (!deleteTarget) return;
        router.delete(
            route("attachments.destroy", [
                teamSlug,
                boardSlug,
                taskId,
                deleteTarget.id,
            ]),
            { preserveScroll: true },
        );
        setDeleteTarget(null);
    };

    return (
        <Box>
            {/* Drop zone */}
            <Box
                role="button"
                tabIndex={0}
                aria-label="Drop files here or click to upload Max 15MB per file"
                onDragOver={(e) => {
                    e.preventDefault();
                    setDragOver(true);
                }}
                onDragLeave={() => setDragOver(false)}
                onDrop={handleDrop}
                onClick={() => fileInputRef.current?.click()}
                onKeyDown={(e) => {
                    if (e.key === "Enter" || e.key === " ") {
                        e.preventDefault();
                        fileInputRef.current?.click();
                    }
                }}
                sx={{
                    border: "1.5px dashed",
                    borderColor: dragOver ? "primary.main" : harbor.faint,
                    borderRadius: "10px",
                    p: 2,
                    textAlign: "center",
                    cursor: "pointer",
                    bgcolor: dragOver ? harbor.track : harbor.countBg,
                    transition:
                        "background-color 150ms ease-out, border-color 150ms ease-out",
                    mb: 1,
                    "&:hover": {
                        borderColor: "primary.main",
                        bgcolor: harbor.track,
                    },
                    "&:focus-visible": {
                        outline: "2px solid",
                        outlineColor: "primary.main",
                        outlineOffset: 2,
                    },
                }}
            >
                <CloudUploadIcon
                    sx={{ fontSize: 26, color: harbor.sub, mb: 0.5 }}
                />
                <Typography sx={{ fontSize: 13, color: harbor.sub }}>
                    Drop files here or click to upload
                </Typography>
                <Typography sx={{ fontSize: 11.5, color: harbor.sub }}>
                    Max 15MB per file
                </Typography>
                <input
                    ref={fileInputRef}
                    type="file"
                    hidden
                    multiple
                    onChange={handleFileSelect}
                />
            </Box>

            {uploading && (
                <LinearProgress
                    variant="determinate"
                    value={uploadProgress}
                    sx={{ mb: 1 }}
                />
            )}

            {uploadError && (
                <Alert
                    severity="error"
                    onClose={() => setUploadError(null)}
                    sx={{ mb: 1, whiteSpace: "pre-line" }}
                >
                    {uploadError}
                </Alert>
            )}

            {/* Image gallery */}
            {imageAttachments.length > 0 && (
                <Box sx={{ mb: 2 }}>
                    <Typography
                        variant="caption"
                        sx={{
                            color: "text.secondary",
                            fontWeight: 600,
                            mb: 1,
                            display: "block",
                        }}
                    >
                        Images ({imageAttachments.length})
                    </Typography>
                    <Box
                        sx={{
                            display: "grid",
                            gridTemplateColumns:
                                "repeat(auto-fill, minmax(120px, 1fr))",
                            gap: 1,
                        }}
                    >
                        {imageAttachments.map((attachment, index) => (
                            <Box
                                key={attachment.id}
                                sx={{
                                    position: "relative",
                                    aspectRatio: "1",
                                    borderRadius: 1,
                                    overflow: "hidden",
                                    cursor: "pointer",
                                    "&:hover .overlay": { opacity: 1 },
                                    "&:focus-within .overlay": { opacity: 1 },
                                }}
                                onClick={() => setLightboxIndex(index)}
                            >
                                <Box
                                    component="img"
                                    src={route("attachments.download", [
                                        teamSlug,
                                        boardSlug,
                                        taskId,
                                        attachment.id,
                                    ])}
                                    alt={attachment.filename}
                                    sx={{
                                        width: "100%",
                                        height: "100%",
                                        objectFit: "cover",
                                        display: "block",
                                    }}
                                />
                                <Box
                                    className="overlay"
                                    sx={{
                                        position: "absolute",
                                        inset: 0,
                                        bgcolor: "rgba(0,0,0,0.5)",
                                        opacity: 0,
                                        transition: "opacity 0.2s",
                                        display: "flex",
                                        flexDirection: "column",
                                        alignItems: "center",
                                        justifyContent: "center",
                                        gap: 0.5,
                                    }}
                                >
                                    <Link
                                        href={route("attachments.view", [
                                            teamSlug,
                                            boardSlug,
                                            taskId,
                                            attachment.id,
                                        ])}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        underline="hover"
                                        variant="caption"
                                        noWrap
                                        sx={{
                                            px: 1,
                                            maxWidth: "100%",
                                            color: "white",
                                        }}
                                        onClick={(e) => e.stopPropagation()}
                                    >
                                        {attachment.filename}
                                    </Link>
                                    <Box sx={{ display: "flex", gap: 0.5 }}>
                                        <Tooltip title="Download">
                                            <IconButton
                                                size="small"
                                                sx={{ color: "white" }}
                                                aria-label={`Download ${attachment.filename}`}
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    handleDownload(attachment);
                                                }}
                                            >
                                                <DownloadIcon fontSize="small" />
                                            </IconButton>
                                        </Tooltip>
                                        <Tooltip title="Delete">
                                            <IconButton
                                                size="small"
                                                sx={{ color: "white" }}
                                                aria-label={`Delete ${attachment.filename}`}
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    setDeleteTarget(attachment);
                                                }}
                                            >
                                                <DeleteIcon fontSize="small" />
                                            </IconButton>
                                        </Tooltip>
                                    </Box>
                                </Box>
                            </Box>
                        ))}
                    </Box>
                </Box>
            )}

            {/* Lightbox */}
            <Lightbox
                open={lightboxIndex >= 0}
                close={() => setLightboxIndex(-1)}
                index={lightboxIndex}
                slides={lightboxSlides}
                plugins={[Zoom, Thumbnails]}
            />

            {/* File list (non-images) */}
            {fileAttachments.length > 0 && (
                <Box>
                    <Typography
                        variant="caption"
                        sx={{
                            color: "text.secondary",
                            fontWeight: 600,
                            mb: 0.5,
                            display: "block",
                        }}
                    >
                        Files ({fileAttachments.length})
                    </Typography>
                    <List dense disablePadding>
                        {fileAttachments.map((attachment) => (
                            <ListItem
                                key={attachment.id}
                                secondaryAction={
                                    <Box sx={{ display: "flex", gap: 0.25 }}>
                                        <Tooltip title="Download">
                                            <IconButton
                                                edge="end"
                                                size="small"
                                                onClick={() =>
                                                    handleDownload(attachment)
                                                }
                                                aria-label={`Download ${attachment.filename}`}
                                            >
                                                <DownloadIcon fontSize="small" />
                                            </IconButton>
                                        </Tooltip>
                                        <Tooltip title="Delete">
                                            <IconButton
                                                edge="end"
                                                size="small"
                                                onClick={() =>
                                                    setDeleteTarget(attachment)
                                                }
                                                color="error"
                                                aria-label={`Delete ${attachment.filename}`}
                                            >
                                                <DeleteIcon fontSize="small" />
                                            </IconButton>
                                        </Tooltip>
                                    </Box>
                                }
                                sx={{ px: 0 }}
                            >
                                <ListItemIcon sx={{ minWidth: 36 }}>
                                    <InsertDriveFileIcon
                                        sx={{ color: "text.secondary" }}
                                    />
                                </ListItemIcon>
                                <ListItemText
                                    primary={
                                        <Link
                                            href={route("attachments.view", [
                                                teamSlug,
                                                boardSlug,
                                                taskId,
                                                attachment.id,
                                            ])}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            underline="hover"
                                            variant="body2"
                                            noWrap
                                            sx={{ display: "block" }}
                                        >
                                            {attachment.filename}
                                        </Link>
                                    }
                                    secondary={`${formatFileSize(attachment.file_size)} ${attachment.user ? `by ${attachment.user.name}` : ""}`}
                                    slotProps={{
                                        secondary: { variant: "caption" },
                                    }}
                                />
                            </ListItem>
                        ))}
                    </List>
                </Box>
            )}

            {attachments.length === 0 && !uploading && (
                <Typography
                    sx={{ fontSize: 12.5, color: harbor.faint, mt: 0.5 }}
                >
                    No attachments yet.
                </Typography>
            )}

            {/* Delete confirmation dialog */}
            <ConfirmDialog
                open={deleteTarget !== null}
                onClose={() => setDeleteTarget(null)}
                onConfirm={handleDeleteConfirm}
                title="Delete Attachment"
                message={`Are you sure you want to delete "${deleteTarget?.filename}"? This action cannot be undone.`}
                confirmLabel="Delete"
                confirmColor="error"
            />
        </Box>
    );
}
