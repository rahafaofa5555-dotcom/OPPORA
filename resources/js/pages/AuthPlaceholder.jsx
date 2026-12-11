import Card from '../components/ui/Card';
import Button from '../components/ui/Button';
import FormField from '../components/ui/FormField';
import { useTheme } from '../context/ThemeContext';

/*
 * Placeholder for Login / Register (Sabreen: feature/authentication).
 * Shows the shared form components in this layout; the real forms replace it.
 * The role switch shows how the theme changes for Company Representatives.
 */
export default function AuthPlaceholder() {
    const { theme, setGuestTheme } = useTheme();

    return (
        <div className="grid max-w-4xl gap-6 md:grid-cols-2">
            <Card title="Log in">
                <div className="space-y-4">
                    <FormField label="Email" name="email" type="email" placeholder="name@uni.edu.ly" />
                    <FormField label="Password" name="password" type="password" placeholder="Password" />
                    <Button className="w-full" disabled>
                        Log in (coming soon)
                    </Button>
                    <p className="text-center text-xs text-muted">Login is being built by Sabreen.</p>
                </div>
            </Card>
            <Card title="Create account">
                <p className="mb-1.5 text-[13px] font-semibold">I am a</p>
                <div className="grid grid-cols-2 rounded-lg bg-subtle p-1">
                    {[
                        ['student', 'Student'],
                        ['company', 'Company Representative'],
                    ].map(([value, label]) => (
                        <button
                            key={value}
                            onClick={() => setGuestTheme(value)}
                            className={
                                'rounded-md py-2 text-sm font-semibold ' +
                                (theme === value ? 'bg-white text-primary shadow-card' : 'text-ink-2')
                            }
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <p className="mt-4 text-xs text-muted">Registration is being built by Sabreen.</p>
            </Card>
        </div>
    );
}
