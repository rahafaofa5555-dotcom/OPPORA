import PageHeader from './PageHeader';
import Card from './ui/Card';

// Placeholder until the real page is built on its feature branch.
export default function ComingSoon({ title, subtitle, owner }) {
    return (
        <>
            <PageHeader title={title} subtitle={subtitle} />
            <Card>
                <p className="py-8 text-center text-ink-2">
                    This page is coming soon{owner ? ` (${owner})` : ''}.
                </p>
            </Card>
        </>
    );
}
