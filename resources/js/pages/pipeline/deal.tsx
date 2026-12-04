import { Head } from '@inertiajs/react';
import type { DealProfileData } from '@/components/crm/deal-profile';
import { DealProfile } from '@/components/crm/deal-profile';
import { withContactDrawer } from '@/components/contacts/contact-drawer';
import { PageBody } from '@/components/page-header';

/** Full deal page. The same view opens as the deal drawer (?deal=<id>) on boards and lists. */
function DealPage(p: DealProfileData) {
    return (
        <>
            <Head title={p.deal.title} />
            <PageBody>
                <DealProfile data={p} variant="page" />
            </PageBody>
        </>
    );
}

DealPage.layout = ({ deal }: DealProfileData) => ({
    breadcrumbs: [
        { title: 'Pipeline', href: `/pipeline?pipeline=${deal.pipeline_id}` },
        { title: deal.title, href: `/deals/${deal.id}`, raw: true },
    ],
});

// The contact / other deals open in the drawer from here too.
export default withContactDrawer(DealPage);
