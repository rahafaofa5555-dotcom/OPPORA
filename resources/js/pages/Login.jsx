import { Link, useLocation, useNavigate } from 'react-router-dom';
import useAuthForm from '../auth/useAuthForm';
import Button from '../components/ui/Button';
import Card from '../components/ui/Card';
import FormField from '../components/ui/FormField';
import { useAuth } from '../context/AuthContext';

export default function Login() {
    const { login } = useAuth();
    const navigate = useNavigate();
    const { state } = useLocation();
    const { handleSubmit, pending, errors, message } = useAuthForm(async (fields) => {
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
                {message && <p role="alert" className="mb-4 text-red-700">{message}</p>}
                <form onSubmit={handleSubmit} noValidate aria-busy={pending}>
                    <fieldset disabled={pending} className="min-w-0 space-y-4">
                        <FormField id="login-email" label="Email" name="email" type="email" autoComplete="username" maxLength={255} required error={errors.email?.[0]} />
                        <FormField id="login-password" label="Password" name="password" type="password" autoComplete="current-password" required error={errors.password?.[0]} />
                        <Button type="submit" className="w-full" disabled={pending}>
                            {pending ? 'Logging in…' : 'Log in'}
                        </Button>
                    </fieldset>
                </form>
                <p className="mt-5 hidden text-center text-ink-2 xl:block">
                    New to OPPORA? <Link className="font-semibold text-primary underline underline-offset-4" to="/register">Create an account</Link>
                </p>
            </Card>
        </div>
    );
}
