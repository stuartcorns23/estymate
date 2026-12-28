import { type PlanInfo } from '@/types';
import { Check } from 'lucide-react';

function limitText(limit: number | null, unit: string) {
    return limit === null ? `Unlimited ${unit}` : `${limit} ${unit}`;
}

export default function PlanFeatures({ plan }: { plan: PlanInfo }) {
    const { limits } = plan;
    const items = [
        limitText(limits.clients, 'clients'),
        limitText(limits.invoices_per_month, 'invoices a month'),
        limitText(limits.estimates_per_month, 'estimates a month'),
        limitText(limits.proformas_per_month, 'pro-forma invoices a month'),
        limitText(limits.deliverynotes_per_month, 'delivery notes a month'),
        limitText(limits.assistant_messages_per_month, 'assistant questions a month'),
        limitText(limits.team_members, limits.team_members === 1 ? 'user' : 'users'),
        ...(plan.features?.tax_return ? ['Tax return figures'] : []),
    ];

    return (
        <ul className="flex-1 space-y-2 text-sm">
            {items.map((item) => (
                <li key={item} className="flex gap-2">
                    <Check className="text-primary mt-0.5 size-4 shrink-0" />
                    <span>{item}</span>
                </li>
            ))}
        </ul>
    );
}
