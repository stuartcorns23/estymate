import AppLogoIcon from '@/components/app-logo-icon';
import PlanFeatures from '@/components/plan-features';
import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/money';
import { type PlanInfo, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';

const whole = (amount: number) => formatMoney(amount).replace(/\.00$/, '');

export default function Welcome({ plans, trialDays }: { plans: PlanInfo[]; trialDays: number }) {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title="Estimates and invoices for UK businesses" />
            <div className="bg-background text-foreground flex min-h-screen flex-col">
                <header className="mx-auto flex w-full max-w-7xl items-center justify-between p-6">
                    <div className="flex items-center gap-2 font-semibold">
                        <AppLogoIcon className="size-6" />
                        Estymate
                    </div>
                    <nav className="flex items-center gap-2">
                        {auth.user ? (
                            <Button asChild>
                                <Link href={route('dashboard')}>Dashboard</Link>
                            </Button>
                        ) : (
                            <>
                                <Button variant="ghost" asChild>
                                    <Link href={route('login')}>Log in</Link>
                                </Button>
                                <Button asChild>
                                    <Link href={route('register')}>Register</Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </header>

                <main className="mx-auto flex w-full max-w-7xl flex-col justify-center gap-6 p-6 py-20">
                    <h1 className="max-w-2xl text-4xl font-semibold tracking-tight lg:text-5xl">Estimates and invoices for UK businesses</h1>
                    <p className="text-muted-foreground max-w-xl text-lg">
                        Send professional quotes, turn them into invoices and get paid, with UK VAT built in.
                    </p>
                    {!auth.user && (
                        <div className="flex flex-wrap items-center gap-3">
                            <Button size="lg" asChild>
                                <Link href={route('register')}>Start your free trial</Link>
                            </Button>
                            <span className="text-muted-foreground text-sm">{trialDays} days free, no card needed</span>
                        </div>
                    )}
                </main>

                <section className="mx-auto w-full max-w-7xl space-y-8 p-6 pb-16">
                    <div className="space-y-2">
                        <h2 className="text-2xl font-semibold tracking-tight">Simple pricing</h2>
                        <p className="text-muted-foreground">Start free, upgrade when you need more. Change or cancel at any time.</p>
                    </div>
                    <div className="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                        {plans.map((plan) => {
                            const saving = plan.price * 12 - plan.yearly_price;

                            return (
                                <div key={plan.key} className="bg-card flex flex-col gap-5 rounded-xl border p-6 shadow-xs">
                                    <div className="space-y-1">
                                        <p className="text-lg font-medium">{plan.name}</p>
                                        <p className="text-4xl font-semibold tracking-tight">
                                            {whole(plan.price)}
                                            <span className="text-muted-foreground text-base font-normal"> /month</span>
                                        </p>
                                        <p className="text-muted-foreground min-h-5 text-sm">
                                            {plan.price === 0
                                                ? 'Free for ever'
                                                : plan.yearly_price > 0 &&
                                                  `or ${whole(plan.yearly_price)} a year${saving > 0 ? `, save ${whole(saving)}` : ''}`}
                                        </p>
                                    </div>
                                    <PlanFeatures plan={plan} />
                                    {!auth.user && (
                                        <Button variant={plan.price === 0 ? 'outline' : 'default'} asChild>
                                            <Link href={route('register')}>{plan.price === 0 ? 'Get started' : 'Start free trial'}</Link>
                                        </Button>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </section>
            </div>
        </>
    );
}
