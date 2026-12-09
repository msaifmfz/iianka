import { yen } from '@/lib/quotation';
import { cn } from '@/lib/utils';
import type { QuotationCalculation } from '@/types/quotation';

export type QuotationInternalPricing = {
    unit_price: string | null;
    note: string | null;
};

export default function QuotationBreakdown({
    calculation,
    internalPricing,
}: {
    calculation: QuotationCalculation;
    internalPricing?: QuotationInternalPricing[];
}) {
    return (
        <section className="overflow-hidden rounded-xl border bg-card">
            <h2 className="border-b p-5 font-semibold">
                内訳明細{' '}
                <span className="text-sm font-normal text-muted-foreground">
                    {calculation.lines.length}件
                </span>
            </h2>
            <div className="overflow-x-auto">
                <table
                    className={cn(
                        'w-full text-sm',
                        internalPricing ? 'min-w-[840px]' : 'min-w-[700px]',
                    )}
                >
                    <thead className="bg-muted/60 text-left text-xs text-muted-foreground">
                        <tr>
                            {['品名・規格', '数量', '単価', '金額', '備考'].map(
                                (label) => (
                                    <th
                                        key={label}
                                        scope="col"
                                        className="p-4 font-medium"
                                    >
                                        {label}
                                    </th>
                                ),
                            )}
                            {internalPricing && (
                                <th
                                    scope="col"
                                    className="border-l bg-primary/10 p-4 text-right font-semibold whitespace-nowrap text-foreground"
                                >
                                    単価（社内用）
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody>
                        {calculation.lines.map((line) => {
                            const pricing =
                                internalPricing?.[line.position - 1];

                            return (
                                <tr key={line.position} className="border-t">
                                    <td className="p-4">
                                        <span className="font-medium">
                                            {line.name}
                                        </span>
                                        <span className="mt-1 block text-xs text-muted-foreground">
                                            {line.specification}
                                        </span>
                                    </td>
                                    <td className="p-4 whitespace-nowrap">
                                        {Number(line.quantity)} {line.unit}
                                    </td>
                                    <td className="p-4 whitespace-nowrap tabular-nums">
                                        {yen(line.unit_price)}
                                    </td>
                                    <td className="p-4 font-medium whitespace-nowrap tabular-nums">
                                        {yen(line.amount)}
                                    </td>
                                    <td className="max-w-xs p-4 text-xs leading-relaxed text-muted-foreground">
                                        {line.note}
                                    </td>
                                    {internalPricing && (
                                        <td className="max-w-3xs border-l bg-primary/5 p-4 text-right align-top">
                                            <div className="font-semibold whitespace-nowrap tabular-nums">
                                                {pricing?.unit_price == null ? (
                                                    <span className="text-xs font-normal text-muted-foreground">
                                                        未入力
                                                    </span>
                                                ) : (
                                                    yen(pricing.unit_price)
                                                )}
                                            </div>
                                            {pricing?.note && (
                                                <p className="mt-1 text-xs leading-relaxed break-words whitespace-pre-wrap text-muted-foreground">
                                                    {pricing.note}
                                                </p>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            <dl className="ml-auto max-w-sm space-y-3 border-t p-5 text-sm">
                {[
                    ['明細合計', calculation.subtotal],
                    ['少量施工加算', calculation.small_job_charge],
                    ['休日加算', calculation.holiday_charge],
                    ['交通費・諸経費', calculation.expenses],
                    ['合計（税別）', calculation.total],
                ].map(([label, value]) => (
                    <div key={label} className="flex justify-between gap-4">
                        <dt>{label}</dt>
                        <dd className="font-medium tabular-nums">
                            {yen(value)}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
