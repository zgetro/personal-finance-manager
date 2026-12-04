import { Head, router } from '@inertiajs/react';
import PasskeyRegistration from '@/components/passkey-register';
import TextLink from '@/components/text-link';
import { dashboard } from '@/routes';

export default function PasskeySetup() {
    const goToDashboard = () => {
        router.visit(dashboard().url);
    };

    return (
        <>
            <Head title="Add a passkey" />

            <div className="space-y-6">
                <PasskeyRegistration
                    onSuccess={goToDashboard}
                    defaultOpen
                />

                <TextLink
                    href={dashboard()}
                    className="mx-auto block text-center text-sm"
                >
                    Skip for now
                </TextLink>
            </div>
        </>
    );
}

PasskeySetup.layout = {
    title: 'Secure your account',
    description:
        'Add a passkey to sign in without a password. You can add more passkeys later in security settings.',
};
