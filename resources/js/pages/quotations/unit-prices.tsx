import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import {
    edit,
    index,
} from '@/actions/App/Http/Controllers/QuotationController';
import QuotationBreakdown from '@/components/quotations/quotation-breakdown';
import type { QuotationInternalPricing } from '@/components/quotations/quotation-breakdown';
import { Button } from '@/components/ui/button';
import type { Quotation } from '@/types/quotation';

export default function QuotationUnitPrices({
    quotation,
    internalPricing,
}: {
    quotation: Pick<
        Quotation,
        'id' | 'number' | 'client_name' | 'project_name' | 'calculation'
    >;
    internalPricing: QuotationInternalPricing[];
}) {
    return (
        <>
            <Head title={`単価確認 ${quotation.number}`} />
            <div className="mx-auto w-full max-w-6xl space-y-6 p-4 md:p-6 xl:p-8">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            {quotation.number}
                        </p>
                        <h1 className="mt-1 text-2xl font-bold">単価確認</h1>
                        <p className="mt-2 text-muted-foreground">
                            {quotation.client_name} · {quotation.project_name}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={index()}>
                                <ArrowLeft className="size-4" />
                                一覧へ
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={edit(quotation.id)}>
                                <Pencil className="size-4" />
                                編集
                            </Link>
                        </Button>
                    </div>
                </header>
                <QuotationBreakdown
                    calculation={quotation.calculation}
                    internalPricing={internalPricing}
                />
            </div>
        </>
    );
}
QuotationUnitPrices.layout = {
    breadcrumbs: [{ title: '見積書', href: index() }],
};
