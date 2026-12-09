import LayoutHeader from "@/Components/Layout/LayoutHeader";
import PageHeader from "@/Components/Layout/PageHeader";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { NotificationPreferences, PageProps } from "@/types";
import { Head } from "@inertiajs/react";
import Box from "@mui/material/Box";
import Paper from "@mui/material/Paper";
import type { ReactElement } from "react";

import ApiTokensSection from "./Partials/ApiTokensSection";
import AppearanceForm from "./Partials/AppearanceForm";
import AuthProviderInfo from "./Partials/AuthProviderInfo";
import DeleteUserForm from "./Partials/DeleteUserForm";
import NotificationPreferencesForm from "./Partials/NotificationPreferencesForm";
import UpdatePasswordForm from "./Partials/UpdatePasswordForm";
import UpdateProfileInformationForm from "./Partials/UpdateProfileInformationForm";

export default function Edit({
    mustVerifyEmail,
    status,
    notificationPreferences,
}: PageProps<{
    mustVerifyEmail: boolean;
    status?: string;
    notificationPreferences: Required<NotificationPreferences>;
}>) {
    return (
        <>
            <Head title="Profile" />
            <LayoutHeader>
                <PageHeader title="Profile" />
            </LayoutHeader>

            <Box
                sx={{
                    maxWidth: "lg",
                    mx: "auto",
                    display: "flex",
                    flexDirection: "column",
                    gap: 3,
                }}
            >
                <Paper variant="outlined" sx={{ p: { xs: 3, sm: 4 } }}>
                    <AuthProviderInfo />
                </Paper>

                <Paper variant="outlined" sx={{ p: { xs: 3, sm: 4 } }}>
                    <UpdateProfileInformationForm
                        mustVerifyEmail={mustVerifyEmail}
                        status={status}
                    />
                </Paper>

                <Paper variant="outlined" sx={{ p: { xs: 3, sm: 4 } }}>
                    <AppearanceForm />
                </Paper>

                <Paper variant="outlined" sx={{ p: { xs: 3, sm: 4 } }}>
                    <UpdatePasswordForm />
                </Paper>

                <Paper variant="outlined" sx={{ p: { xs: 3, sm: 4 } }}>
                    <NotificationPreferencesForm
                        preferences={notificationPreferences}
                    />
                </Paper>

                <Paper variant="outlined" sx={{ p: { xs: 3, sm: 4 } }}>
                    <ApiTokensSection />
                </Paper>

                <Paper variant="outlined" sx={{ p: { xs: 3, sm: 4 } }}>
                    <DeleteUserForm />
                </Paper>
            </Box>
        </>
    );
}

Edit.layout = (page: ReactElement) => (
    <AuthenticatedLayout>{page}</AuthenticatedLayout>
);
