import ConfirmDialog from "@/Components/Common/ConfirmDialog";
import { formatTimestamp } from "@/utils/formatTimestamp";
import { router } from "@inertiajs/react";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Chip from "@mui/material/Chip";
import Typography from "@mui/material/Typography";
import axios from "axios";
import { useCallback, useEffect, useState } from "react";

interface ConnectedApp {
    id: string;
    name: string;
    access: "read" | "write" | "manage" | null;
    connected_at: string | null;
    last_active_at: string | null;
}

/**
 * Apps connected to the MCP server with OAuth (Claude.ai, Claude Desktop).
 * Shown under API tokens; hidden when OAuth sign-in is off and nothing is
 * connected.
 */
export default function ConnectedAppsSection() {
    const [apps, setApps] = useState<ConnectedApp[] | null>(null);
    const [enabled, setEnabled] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);
    const [target, setTarget] = useState<ConnectedApp | null>(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [revoking, setRevoking] = useState(false);

    const loadApps = useCallback(() => {
        axios
            .get<{ enabled: boolean; data: ConnectedApp[] }>(
                route("profile.oauth-apps.index"),
            )
            .then((response) => {
                setApps(response.data.data);
                setEnabled(response.data.enabled);
                setLoadFailed(false);
            })
            .catch(() => setLoadFailed(true));
    }, []);

    useEffect(() => {
        loadApps();
    }, [loadApps]);

    const confirmRevoke = () => {
        if (!target || revoking) return;
        setRevoking(true);
        router.delete(route("profile.oauth-apps.destroy", target.id), {
            preserveScroll: true,
            onSuccess: () => loadApps(),
            onFinish: () => {
                setRevoking(false);
                setConfirmOpen(false);
            },
        });
    };

    if (!loadFailed && (apps === null || (!enabled && apps.length === 0))) {
        return null;
    }

    return (
        <Box
            component="section"
            aria-labelledby="connected-apps-heading"
            sx={{ mt: 4 }}
        >
            <Typography
                id="connected-apps-heading"
                variant="subtitle1"
                component="h3"
                sx={{ fontWeight: 600, mb: 0.5 }}
            >
                Connected apps
            </Typography>
            <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                AI apps such as Claude that you signed in to PulseBoard&apos;s
                MCP server. They act as you, with the access you chose when
                connecting.
            </Typography>

            {loadFailed && (
                <Alert
                    severity="error"
                    action={
                        <Button color="inherit" size="small" onClick={loadApps}>
                            Retry
                        </Button>
                    }
                >
                    Couldn&apos;t load your connected apps.
                </Alert>
            )}

            {apps !== null && apps.length === 0 && (
                <Typography variant="body2" color="text.secondary">
                    No apps are connected.
                </Typography>
            )}

            {apps !== null && apps.length > 0 && (
                <Box
                    component="ul"
                    aria-label="Your connected apps"
                    sx={{ listStyle: "none", m: 0, p: 0 }}
                >
                    {apps.map((app) => (
                        <Box
                            component="li"
                            key={app.id}
                            sx={{
                                display: "flex",
                                alignItems: { xs: "flex-start", sm: "center" },
                                flexDirection: { xs: "column", sm: "row" },
                                gap: { xs: 1, sm: 2 },
                                py: 1.5,
                                borderTop: 1,
                                borderColor: "divider",
                            }}
                        >
                            <Box sx={{ flex: 1, minWidth: 0 }}>
                                <Box
                                    sx={{
                                        display: "flex",
                                        alignItems: "center",
                                        flexWrap: "wrap",
                                        gap: 1,
                                    }}
                                >
                                    <Typography
                                        variant="body2"
                                        sx={{
                                            fontWeight: 600,
                                            overflowWrap: "anywhere",
                                        }}
                                    >
                                        {app.name}
                                    </Typography>
                                    {app.access && (
                                        <Chip
                                            label={app.access}
                                            size="small"
                                            variant="outlined"
                                        />
                                    )}
                                </Box>
                                <Typography
                                    variant="body2"
                                    color="text.secondary"
                                    sx={{ mt: 0.5 }}
                                >
                                    Connected{" "}
                                    {app.connected_at
                                        ? formatTimestamp(app.connected_at)
                                        : "—"}{" "}
                                    · Last active{" "}
                                    {app.last_active_at
                                        ? formatTimestamp(app.last_active_at)
                                        : "—"}
                                </Typography>
                            </Box>
                            <Button
                                color="error"
                                size="small"
                                onClick={() => {
                                    setTarget(app);
                                    setConfirmOpen(true);
                                }}
                                aria-label={`Disconnect ${app.name}`}
                            >
                                Disconnect
                            </Button>
                        </Box>
                    ))}
                </Box>
            )}

            <ConfirmDialog
                open={confirmOpen}
                onClose={() => setConfirmOpen(false)}
                onConfirm={confirmRevoke}
                title="Disconnect app?"
                message={
                    <>
                        <strong>{target?.name}</strong> will lose access to
                        PulseBoard immediately. To use it again, connect it and
                        approve access again.
                    </>
                }
                confirmLabel="Disconnect"
                confirmColor="error"
            />
        </Box>
    );
}
