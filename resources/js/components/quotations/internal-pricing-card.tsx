import { useId } from 'react';
import FormField from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { yen } from '@/lib/quotation';
import type {
    CatalogItem,
    QuotationItem,
    QuotationPreviewCalculation,
} from '@/types/quotation';

/** Formats a loss as "-¥300" (yen() alone would give "¥-300"). */
const negativeYen = (value: string) => `-${yen(Math.abs(Number(value)))}`;

export default function InternalPricingCard({
    items,
    catalog,
    errors,
    pricing,
    onChange,
}: {
    items: QuotationItem[];
    catalog: CatalogItem[];
    errors: Record<string, string>;
    pricing: QuotationPreviewCalculation['internal_pricing'];
    onChange: (index: number, value: string) => void;
}) {
    const id = useId();

    return (
        <section
            aria-labelledby={`${id}-title`}
            className="space-y-4 rounded-xl border bg-card p-5 shadow-sm"
        >
            <div className="space-y-1">
                <h2 id={`${id}-title`} className="font-semibold">
                    単価（社内用）
                </h2>
                <p
                    id={`${id}-hint`}
                    className="text-xs leading-relaxed text-muted-foreground"
                >
                    材料費・加工費など、回収したい費用を税別の円単価で手入力します。PDFには表示されません。
                </p>
            </div>
            <ol className="divide-y">
                {items.map((item, index) => {
                    const product = catalog.find(
                        (entry) => entry.id === item.catalog_id,
                    );
                    const name =
                        item.mode === 'free'
                            ? item.free_name || '自由入力'
                            : product
                              ? `${product.name} ${product.specification}`
                              : '品目未選択';
                    const error = errors[`items.${index}.internal_unit_price`];
                    const line = pricing?.lines[index];
                    const belowCost = line && Number(line.unit_difference) < 0;

                    return (
                        <li
                            key={index}
                            className="space-y-2 py-3 first:pt-0 last:pb-0"
                        >
                            <FormField
                                label={`${index + 1}. ${name}`}
                                error={error}
                            >
                                <Input
                                    type="number"
                                    min="0"
                                    max="10000000"
                                    step="0.01"
                                    placeholder="未入力"
                                    aria-describedby={`${id}-hint`}
                                    aria-invalid={Boolean(error)}
                                    value={item.internal_unit_price ?? ''}
                                    onChange={(event) =>
                                        onChange(index, event.target.value)
                                    }
                                />
                            </FormField>
                            <div aria-live="polite" className="text-xs">
                                {line && Number(line.unit_difference) > 0 ? (
                                    <>
                                        <p className="font-medium">
                                            利益 {yen(line.unit_difference)}
                                            ／単位
                                        </p>
                                        <p className="text-muted-foreground">
                                            この項目で{' '}
                                            {yen(line.line_difference)}
                                        </p>
                                    </>
                                ) : belowCost ? (
                                    <div className="text-red-700 dark:text-red-300">
                                        <p className="font-medium">
                                            単価を下回っています（
                                            {negativeYen(line.unit_difference)}
                                            ／単位）
                                        </p>
                                        <p>
                                            この項目で{' '}
                                            {negativeYen(line.line_difference)}
                                        </p>
                                    </div>
                                ) : line ? (
                                    <p className="font-medium">
                                        単価と同額です（利益なし）
                                    </p>
                                ) : null}
                            </div>
                        </li>
                    );
                })}
            </ol>
            {pricing?.net_below_cost && (
                <p
                    role="status"
                    className="rounded-lg bg-red-50 p-3 text-xs text-red-700 dark:bg-red-950/40 dark:text-red-300"
                >
                    NET参考額が、入力した各項目の単価から計算した合計を下回っています。
                </p>
            )}
        </section>
    );
}
