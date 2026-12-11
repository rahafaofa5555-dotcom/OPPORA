import Button from '../components/ui/Button';

export default function NotFound() {
    return (
        <section className="py-16 text-center">
            <p className="text-sm font-semibold text-primary">404</p>
            <h1 className="mt-2 text-2xl font-bold text-ink">Page not found</h1>
            <p className="mt-2 text-ink-2">The page you're looking for doesn't exist.</p>
            <Button to="/" className="mt-6">
                Go home
            </Button>
        </section>
    );
}
