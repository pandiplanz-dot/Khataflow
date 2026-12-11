import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type BankAccount, BankAccountDialog } from '@/pages/banking';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, Download, EyeOff, Pencil, Undo2, Upload, Wand2 } from 'lucide-react';
import { FormEventHandler, useMemo, useRef, useState } from 'react';

interface Source {
    label: string;
    route: string;
    id: number | null;
}

interface BookLine {
    id: number;
    date: string;
    narration: string | null;
    contact: string | null;
    amount: string;
    source: Source;
}

interface StatementLine {
    id: number;
    txn_date: string;
    description: string;
    reference: string | null;
    amount: string;
    balance: string | null;
    import_batch: string;
}

interface Props {
    account: BankAccount;
    summary: { book_balance: string; statement_balance: string | null; open_statement: number; open_book: number; matched: number; ignored: number };
    open: (StatementLine & { suggestions: number[] })[];
    bookLines: BookLine[];
    done: (StatementLine & { ignored: boolean; book: { date: string; narration: string | null; source: Source } | null })[] | null;
    showMatched: boolean;
    recordAccounts: { id: number; code: string | null; name: string; type: string }[];
    types: Record<string, string>;
    window: number;
}

const sourceHref = (s: Source) => (s.id ? route(s.route, s.id) : route(s.route));

export default function BankAccountShow({ account, summary, open, bookLines, done, showMatched, recordAccounts, types, window }: Props) {
    const can = useCan();
    const matchError = (usePage().props.errors as Record<string, string>).match;
    const reconcile = can('banking.reconcile');
    const [editing, setEditing] = useState(false);
    const [recording, setRecording] = useState<StatementLine | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);

    const books = useMemo(() => new Map(bookLines.map((b) => [b.id, b])), [bookLines]);
    const claimed = new Set(open.flatMap((l) => l.suggestions));
    const difference = summary.statement_balance === null ? null : Number(summary.statement_balance) - Number(summary.book_balance);
    const lastBatch = open.at(-1)?.import_batch;

    const importFile = (file: File | undefined) => {
        if (!file) return;
        router.post(
            route('banking.import', account.id),
            { file },
            { forceFormData: true, preserveScroll: true, onFinish: () => fileInput.current && (fileInput.current.value = '') },
        );
    };
    const post = (name: string, id: number, data: Record<string, number> = {}) => router.post(route(name, id), data, { preserveScroll: true });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Banking', href: route('banking.index') },
                { title: account.name, href: route('banking.show', account.id) },
            ]}
        >
            <Head title={account.name} />
            <div className="space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="flex items-center gap-2 text-xl font-semibold tracking-tight">
                            {account.name}
                            {reconcile && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="size-7"
                                    onClick={() => setEditing(true)}
                                    aria-label="Edit bank details"
                                >
                                    <Pencil className="size-3.5" />
                                </Button>
                            )}
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            {[
                                account.bank_name,
                                account.bank_account_number && `A/c ${account.bank_account_number}`,
                                account.bank_ifsc && `IFSC ${account.bank_ifsc}`,
                            ]
                                .filter(Boolean)
                                .join(' · ') || 'No bank details yet'}
                        </p>
                    </div>
                    {reconcile && (
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" asChild>
                                <a href={route('banking.sample')}>
                                    <Download className="size-4" /> Sample CSV
                                </a>
                            </Button>
                            {summary.open_statement > 0 && (
                                <Button
                                    variant="outline"
                                    onClick={() => router.post(route('banking.auto-match', account.id), {}, { preserveScroll: true })}
                                >
                                    <Wand2 className="size-4" /> Auto-match
                                </Button>
                            )}
                            <input
                                ref={fileInput}
                                type="file"
                                accept=".csv,text/csv"
                                className="hidden"
                                onChange={(e) => importFile(e.target.files?.[0])}
                            />
                            <Button onClick={() => fileInput.current?.click()}>
                                <Upload className="size-4" /> Import statement
                            </Button>
                        </div>
                    )}
                </div>

                {matchError && (
                    <p
                        role="alert"
                        className="rounded-lg border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
                    >
                        {matchError}
                    </p>
                )}

                <div className="grid gap-3 sm:grid-cols-4">
                    <Tile label="Per bank statement" value={summary.statement_balance === null ? '—' : formatMoney(summary.statement_balance)} />
                    <Tile label="In your books" value={formatMoney(summary.book_balance)} />
                    <Tile
                        label="Difference"
                        value={difference === null ? '—' : formatMoney(difference)}
                        hint={difference === null ? 'Import a statement' : difference === 0 ? 'Balances agree' : 'Usually items not yet matched'}
                    />
                    <Tile
                        label="To reconcile"
                        value={String(summary.open_statement)}
                        hint={`${summary.matched} matched · ${summary.ignored} ignored`}
                    />
                </div>

                <section className="space-y-2">
                    <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Statement lines to reconcile</h2>
                    {open.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border border-dashed px-4 py-6 text-center text-sm">
                            {summary.statement_balance === null
                                ? 'Download your statement from net banking as CSV and import it. Columns are recognised by name (Date, Narration, Withdrawal, Deposit…).'
                                : 'Everything on the statement is reconciled.'}
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="px-3 py-2 font-medium whitespace-nowrap">Date</th>
                                        <th className="px-3 py-2 font-medium">Description</th>
                                        <th className="px-3 py-2 text-right font-medium whitespace-nowrap">Money in</th>
                                        <th className="px-3 py-2 text-right font-medium whitespace-nowrap">Money out</th>
                                        <th className="px-3 py-2 font-medium">Match in your books</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {open.map((line) => (
                                        <OpenRow
                                            key={line.id}
                                            line={line}
                                            books={books}
                                            bookLines={bookLines}
                                            reconcile={reconcile}
                                            window={window}
                                            onMatch={(bookId) => post('statement-lines.match', line.id, { journal_line_id: bookId })}
                                            onIgnore={() => post('statement-lines.ignore', line.id)}
                                            onRecord={() => setRecording(line)}
                                        />
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {reconcile && lastBatch && (
                        <Button
                            variant="ghost"
                            size="sm"
                            className="text-muted-foreground"
                            onClick={() =>
                                confirm('Remove the unmatched lines from the last import?') &&
                                router.delete(route('banking.imports.destroy', [account.id, lastBatch]), { preserveScroll: true })
                            }
                        >
                            <Undo2 className="size-4" /> Undo last import
                        </Button>
                    )}
                </section>

                <section className="space-y-2">
                    <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">
                        In your books, not on the statement <span className="font-normal normal-case">· {summary.open_book}</span>
                    </h2>
                    <p className="text-muted-foreground text-xs">
                        Cheques not yet cleared, or entries from after the statement period. Entries a statement line could match are marked.
                    </p>
                    {bookLines.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border border-dashed px-4 py-4 text-sm">Nothing waiting.</p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <tbody className="divide-y">
                                    {bookLines.map((b) => (
                                        <tr key={b.id} className={cn(claimed.has(b.id) && 'bg-muted/40')}>
                                            <td className="px-3 py-2 whitespace-nowrap">{formatDate(b.date)}</td>
                                            <td className="px-3 py-2">
                                                <Link href={sourceHref(b.source)} className="font-medium hover:underline">
                                                    {b.source.label}
                                                </Link>
                                                <span className="text-muted-foreground ml-2">{b.contact ?? b.narration}</span>
                                            </td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                                <SignedAmount amount={b.amount} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section className="space-y-2">
                    <div className="flex items-center justify-between">
                        <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Reconciled</h2>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('banking.show', { account: account.id, matched: showMatched ? 0 : 1 })} preserveScroll>
                                {showMatched ? 'Hide' : `Show ${summary.matched + summary.ignored} reconciled lines`}
                            </Link>
                        </Button>
                    </div>
                    {done && (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <tbody className="divide-y">
                                    {done.length === 0 && (
                                        <tr>
                                            <td className="text-muted-foreground px-3 py-4">Nothing reconciled yet.</td>
                                        </tr>
                                    )}
                                    {done.map((l) => (
                                        <tr key={l.id}>
                                            <td className="px-3 py-2 whitespace-nowrap">{formatDate(l.txn_date)}</td>
                                            <td className="px-3 py-2">{l.description}</td>
                                            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                                                <SignedAmount amount={l.amount} />
                                            </td>
                                            <td className="px-3 py-2">
                                                {l.book ? (
                                                    <span className="flex items-center gap-1.5">
                                                        <Check className="size-4 text-emerald-600" aria-hidden />
                                                        <Link href={sourceHref(l.book.source)} className="hover:underline">
                                                            {l.book.source.label}
                                                        </Link>
                                                        <span className="text-muted-foreground">{formatDate(l.book.date)}</span>
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground flex items-center gap-1.5">
                                                        <EyeOff className="size-4" aria-hidden /> Ignored
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-2 text-right">
                                                {reconcile && (
                                                    <Button variant="ghost" size="sm" onClick={() => post('statement-lines.unmatch', l.id)}>
                                                        Undo
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

            {editing && <BankAccountDialog account={account} onClose={() => setEditing(false)} />}
            {recording && <RecordDialog line={recording} accounts={recordAccounts} types={types} onClose={() => setRecording(null)} />}
        </AppLayout>
    );
}

function OpenRow({
    line,
    books,
    bookLines,
    reconcile,
    window,
    onMatch,
    onIgnore,
    onRecord,
}: {
    line: StatementLine & { suggestions: number[] };
    books: Map<number, BookLine>;
    bookLines: BookLine[];
    reconcile: boolean;
    window: number;
    onMatch: (bookId: number) => void;
    onIgnore: () => void;
    onRecord: () => void;
}) {
    // Suggestions first (same amount, within the date window), then any other entry with the same amount.
    const sameAmount = bookLines.filter((b) => b.amount === line.amount && !line.suggestions.includes(b.id));
    const options = [...line.suggestions.map((id) => books.get(id)!).filter(Boolean), ...sameAmount];
    const [chosen, setChosen] = useState<number | ''>(options[0]?.id ?? '');
    const amount = Number(line.amount);

    return (
        <tr className="align-top">
            <td className="px-3 py-2 whitespace-nowrap">{formatDate(line.txn_date)}</td>
            <td className="max-w-xs px-3 py-2">
                <div className="break-words">{line.description}</div>
                {line.reference && <div className="text-muted-foreground text-xs">Ref {line.reference}</div>}
            </td>
            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{amount > 0 ? formatMoney(amount) : ''}</td>
            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">{amount < 0 ? formatMoney(-amount) : ''}</td>
            <td className="min-w-72 px-3 py-2">
                {options.length > 0 ? (
                    <div className="flex flex-wrap items-center gap-2">
                        <NativeSelect
                            aria-label="Matching entry"
                            className="h-8 max-w-64"
                            value={chosen}
                            onChange={(e) => setChosen(Number(e.target.value))}
                            disabled={!reconcile}
                        >
                            {options.map((b) => (
                                <option key={b.id} value={b.id}>
                                    {formatDate(b.date)} · {b.source.label}
                                    {b.contact ? ` · ${b.contact}` : ''}
                                    {line.suggestions.includes(b.id) ? '' : ` (over ${window} days apart)`}
                                </option>
                            ))}
                        </NativeSelect>
                        {reconcile && (
                            <Button size="sm" onClick={() => chosen && onMatch(chosen)}>
                                Match
                            </Button>
                        )}
                    </div>
                ) : (
                    <span className="text-muted-foreground text-xs">No entry with this amount in your books.</span>
                )}
                {reconcile && (
                    <div className="mt-1 flex gap-1">
                        <Button variant="link" size="sm" className="h-auto px-0 text-xs" onClick={onRecord}>
                            Record as new entry
                        </Button>
                        <span className="text-muted-foreground text-xs">·</span>
                        <Button variant="link" size="sm" className="text-muted-foreground h-auto px-0 text-xs" onClick={onIgnore}>
                            Ignore
                        </Button>
                    </div>
                )}
            </td>
        </tr>
    );
}

function RecordDialog({
    line,
    accounts,
    types,
    onClose,
}: {
    line: StatementLine;
    accounts: Props['recordAccounts'];
    types: Record<string, string>;
    onClose: () => void;
}) {
    const moneyIn = Number(line.amount) > 0;
    const { data, setData, post, errors, processing } = useForm({ account_id: '' });
    const grouped = Object.entries(types).map(([type, label]) => [label, accounts.filter((a) => a.type === type)] as const);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('statement-lines.record', line.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogTitle>Record as new entry</DialogTitle>
                <DialogDescription>
                    {formatDate(line.txn_date)} · {line.description} · {moneyIn ? 'money in' : 'money out'}{' '}
                    {formatMoney(Math.abs(Number(line.amount)))}. A journal is created and matched to this line, e.g. bank charges, interest or a
                    transfer between your accounts.
                </DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-1.5">
                        <label htmlFor="record_account" className="text-sm font-medium">
                            {moneyIn ? 'Money came from (credit)' : 'Money went to (debit)'}
                        </label>
                        <NativeSelect id="record_account" value={data.account_id} onChange={(e) => setData('account_id', e.target.value)} autoFocus>
                            <option value="">Choose an account…</option>
                            {grouped.map(
                                ([label, list]) =>
                                    list.length > 0 && (
                                        <optgroup key={label} label={label}>
                                            {list.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.code ? `${a.code} · ` : ''}
                                                    {a.name}
                                                </option>
                                            ))}
                                        </optgroup>
                                    ),
                            )}
                        </NativeSelect>
                        {(errors.account_id || (errors as Record<string, string>).match) && (
                            <p className="text-sm text-red-600">{errors.account_id || (errors as Record<string, string>).match}</p>
                        )}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button disabled={processing || !data.account_id}>Record and match</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Tile({ label, value, hint }: { label: string; value: string; hint?: string }) {
    return (
        <div className="rounded-lg border px-4 py-3">
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className="mt-1 text-lg font-semibold tabular-nums">{value}</div>
            {hint && <div className="text-muted-foreground text-xs">{hint}</div>}
        </div>
    );
}

function SignedAmount({ amount }: { amount: string }) {
    const n = Number(amount);
    return (
        <>
            {n < 0 ? '−' : '+'}
            {formatMoney(Math.abs(n))}
        </>
    );
}
