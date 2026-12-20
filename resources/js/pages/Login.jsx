import { Link, useLocation, useNavigate } from 'react-router-dom';
import useAuthForm from '../auth/useAuthForm';
import Button from '../components/ui/Button';
import Card from '../components/ui/Card';
import FormField from '../components/ui/FormField';
import GoogleButton from '../components/GoogleButton';
import Recaptcha from '../components/Recaptcha';
import { useAuth } from '../context/AuthContext';

const GOOGLE_ERRORS = {
    failed: 'Google sign-in did not finish. Please try again.',
    unverified: 'Your Google account has no verified email address.',
};

export default function Login() {
    const { login } = useAuth();
    const navigate = useNavigate();
    const { state, search } = useLocation();
    const googleError = GOOGLE_ERRORS[new URLSearchParams(search).get('google')];
    const { handleSubmit, pending, errors, message, attempt } = useAuthForm(async (fields) => {
        const destination = await login(fields);
        navigate(destination, { replace: true });
    });

    return (
        <div className="mx-auto max-w-md">
            <Card title="Log in">
                {state?.registered && (
                    <p role="status" className="mb-4 rounded-lg bg-primary-light px-4 py-3 text-primary">
                        Your account is ready. Log in to continue.
                    </p>
                )}
                {(message || googleError) && <p role="alert" className="mb-4 text-red-700">{message || googleError}</p>}
                <form onSubmit={handleSubmit} noValidate aria-busy={pending}>
                    <fieldset disabled={pending} className="min-w-0 space-y-4">
                        <FormField id="login-email" label="Email" name="email" type="email" autoComplete="username" maxLength={255} required error={errors.email?.[0]} />
                        <FormField id="login-password" label="Password" name="password" type="password" autoComplete="current-password" required error={errors.password?.[0]} />
                        <Recaptcha key={attempt} error={errors['g-recaptcha-response']?.[0]} />
                        <Button type="submit" className="w-full" disabled={pending}>
                            {pending ? 'Logging in…' : 'Log in'}
                        </Button>
                    </fieldset>
                </form>
                <GoogleButton />
                <p className="mt-5 text-center text-ink-2">
                    Don&apos;t have an account? <Link className="font-semibold text-primary underline underline-offset-4" to="/register">Create an account</Link>
                </p>
                <p className="mt-2 text-center text-ink-2">
                    Hiring? <Link className="font-semibold text-primary underline underline-offset-4" to="/register?role=company">Create a company account</Link>
                </p>
            </Card>
        </div>
    );
}
