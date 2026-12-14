import GuestLayout from "@/Layouts/GuestLayout";
import type { PageProps } from "@/types";
import { Head, usePage } from "@inertiajs/react";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import FormControl from "@mui/material/FormControl";
import FormControlLabel from "@mui/material/FormControlLabel";
import FormLabel from "@mui/material/FormLabel";
import Radio from "@mui/material/Radio";
import RadioGroup from "@mui/material/RadioGroup";
import Typography from "@mui/material/Typography";
import { type ReactElement, useId, useState } from "react";

type AccessLevel = "read" | "write" | "manage";

interface AuthorizeProps {
    client: { id: string; name: string; redirect_host: string };
    levels: AccessLevel[];
    requestedLevel: AccessLevel;
    authToken: string;
    csrfToken: string;
    approveUrl: string;
    denyUrl: string;
}

const LEVEL_TEXT: Record<AccessLevel, { label: string; help: string }> = {
    read: {
        label: "Read only",
        help: "View teams, boards, tasks and comments you can already see.",
    },
    write: {
        label: "Read and write",
        help: "Also create, update, move and delete tasks, comments and checklists.",
    },
    manage: {
        label: "Read, write and manage",
        help: "Also make structural changes: boards, columns, custom fields, labels and team members. Your team role still applies, so only what you could change in the app.",
    },
};

/**
 * OAuth consent screen for MCP clients (Claude.ai, Claude Desktop, ...).
 *
 * Plain HTML forms rather than Inertia visits: approving or denying ends in
 * a redirect to the client's own site, which an XHR can't follow.
 */
export default function Authorize({
    client,
    levels,
    requestedLevel,
    authToken,
    csrfToken,
    approveUrl,
    denyUrl,
}: AuthorizeProps) {
    const { auth } = usePage<PageProps>().props;
    const [access, setAccess] = useState<AccessLevel>(requestedLevel);
    const [submitting, setSubmitting] = useState(false);
    const id = useId();
    const approveFormId = `${id}-approve`;

    return (
        <>
            <Head title={`Connect ${client.name}`} />

            <Typography variant="h5" component="h1" gutterBottom>
                Connect {client.name} to PulseBoard?
            </Typography>
            <Typography variant="body2" sx={{ color: "text.secondary" }}>
                <strong>{client.name}</strong> wants to use PulseBoard as{" "}
                <strong>{auth.user.name}</strong> ({auth.user.email}). It will
                see the teams and boards you can see, and its changes will show
                under your name.
            </Typography>

            <Alert severity="warning" sx={{ mt: 2 }}>
                Only continue if you started this from{" "}
                <strong>{client.redirect_host}</strong>. You&apos;ll be sent
                back there.
            </Alert>

            <Box
                component="form"
                id={approveFormId}
                method="post"
                action={approveUrl}
                onSubmit={() => setSubmitting(true)}
                sx={{ mt: 3 }}
            >
                <input type="hidden" name="_token" value={csrfToken} />
                <input type="hidden" name="auth_token" value={authToken} />
                <FormControl>
                    <FormLabel id={`${id}-access`}>Access</FormLabel>
                    <RadioGroup
                        name="access"
                        aria-labelledby={`${id}-access`}
                        value={access}
                        onChange={(e) =>
                            setAccess(e.target.value as AccessLevel)
                        }
                    >
                        {levels.map((level) => (
                            <FormControlLabel
                                key={level}
                                value={level}
                                control={<Radio />}
                                sx={{ alignItems: "flex-start", mt: 1 }}
                                label={
                                    <Box sx={{ pt: 1 }}>
                                        <Typography
                                            variant="body2"
                                            sx={{ fontWeight: 600 }}
                                        >
                                            {LEVEL_TEXT[level].label}
                                        </Typography>
                                        <Typography
                                            variant="body2"
                                            sx={{ color: "text.secondary" }}
                                        >
                                            {LEVEL_TEXT[level].help}
                                        </Typography>
                                    </Box>
                                }
                            />
                        ))}
                    </RadioGroup>
                </FormControl>
            </Box>

            <Typography variant="body2" sx={{ color: "text.secondary", mt: 2 }}>
                You can disconnect it at any time under Profile → API tokens.
            </Typography>

            <Box
                component="form"
                method="post"
                action={denyUrl}
                onSubmit={() => setSubmitting(true)}
                sx={{
                    display: "flex",
                    justifyContent: "flex-end",
                    gap: 1.5,
                    mt: 3,
                }}
            >
                <input type="hidden" name="_token" value={csrfToken} />
                <input type="hidden" name="_method" value="DELETE" />
                <input type="hidden" name="auth_token" value={authToken} />
                <Button type="submit" disabled={submitting}>
                    Cancel
                </Button>
                <Button
                    type="submit"
                    form={approveFormId}
                    variant="contained"
                    disabled={submitting}
                >
                    Allow access
                </Button>
            </Box>
        </>
    );
}

Authorize.layout = (page: ReactElement) => <GuestLayout>{page}</GuestLayout>;
