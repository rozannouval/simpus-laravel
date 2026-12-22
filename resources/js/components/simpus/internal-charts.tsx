import { useId, useState } from 'react';
import { cn } from '@/lib/utils';

export type AvailabilitySegment = {
    key: string;
    label: string;
    count: number;
    color: string;
};

export type OnTimeMonthItem = {
    bulan: string;
    persen: number | null;
    tepat_waktu: number;
    total_kembali: number;
};

export type CirculationPoint = {
    tanggal: string;
    label: string;
    pinjam: number;
    kembali: number;
};

const numberFmt = new Intl.NumberFormat('id-ID');

function polarToCartesian(
    cx: number,
    cy: number,
    r: number,
    angleDeg: number,
): [number, number] {
    const rad = (angleDeg * Math.PI) / 180;
    return [cx + r * Math.cos(rad), cy + r * Math.sin(rad)];
}

export function BookAvailabilityDonut({
    segments,
    total,
}: {
    segments: AvailabilitySegment[];
    total: number;
}) {
    const nonZeroSegments = segments.filter((s) => s.count > 0);
    const maxCount = nonZeroSegments.reduce(
        (acc, seg) => Math.max(acc, seg.count),
        0,
    );

    const cx = 66;
    const cy = 66;
    const baseR = 54;

    if (total <= 0 || nonZeroSegments.length === 0) {
        return (
            <div className="flex flex-wrap items-center gap-3.5 pt-2 sm:flex-nowrap xl:gap-5">
                <div className="relative flex size-[112px] shrink-0 items-center justify-center lg:size-[126px] xl:size-[132px]">
                    <svg
                        viewBox="0 0 132 132"
                        className="size-full"
                        role="img"
                        aria-label="Belum ada data ketersediaan buku"
                    >
                        <circle
                            cx={cx}
                            cy={cy}
                            r={baseR - 4}
                            fill="var(--internal-track)"
                        />
                    </svg>
                    <span className="absolute text-[12px] font-medium text-muted-foreground">
                        0 unit
                    </span>
                </div>
                <div className="flex min-w-0 flex-1 flex-col gap-3">
                    {segments.map((seg) => (
                        <div key={seg.key} className="flex items-start gap-2.5">
                            <span
                                aria-hidden="true"
                                className="mt-1.5 size-2 shrink-0 rounded-full"
                                style={{ backgroundColor: seg.color }}
                            />
                            <div className="flex min-w-0 flex-col leading-tight">
                                <span className="text-[13px] text-muted-foreground">
                                    {seg.label}
                                </span>
                                <span className="mt-0.5 text-[14px] font-bold text-foreground tabular-nums">
                                    0
                                </span>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        );
    }

    let currentAngle = -135;
    const slices = nonZeroSegments.map((seg) => {
        const fraction = seg.count / total;
        const startAngle = currentAngle;
        const endAngle = startAngle + fraction * 360;
        const midAngle = (startAngle + endAngle) / 2;
        const isSingle = nonZeroSegments.length === 1;
        const isLargest =
            !isSingle && seg.count === maxCount && fraction > 0.45;
        const offset = isLargest ? 3 : 0;
        const radius = baseR + (isLargest ? 5 : 0);
        const [ox, oy] = polarToCartesian(0, 0, offset, midAngle);
        const sliceCx = cx + ox;
        const sliceCy = cy + oy;
        const [sx, sy] = polarToCartesian(sliceCx, sliceCy, radius, startAngle);
        const [ex, ey] = polarToCartesian(sliceCx, sliceCy, radius, endAngle);
        const largeArc = fraction > 0.5 ? 1 : 0;
        const [lx, ly] = polarToCartesian(
            sliceCx,
            sliceCy,
            radius * 0.62,
            midAngle,
        );
        currentAngle = endAngle;

        return {
            ...seg,
            fraction,
            percent: Math.round(fraction * 100),
            isSingle,
            sliceCx,
            sliceCy,
            radius,
            path: `M ${sliceCx} ${sliceCy} L ${sx} ${sy} A ${radius} ${radius} 0 ${largeArc} 1 ${ex} ${ey} Z`,
            lx,
            ly,
            darkText: seg.color.toUpperCase() === '#FAC955',
        };
    });

    return (
        <div className="flex items-center gap-3.5 pt-2 xl:gap-5">
            <svg
                viewBox="0 0 132 132"
                className="size-[110px] shrink-0 lg:size-[124px] xl:size-[132px]"
                role="img"
                aria-label={`Diagram ketersediaan buku: ${segments
                    .map((s) => `${s.label} ${s.count}`)
                    .join(', ')}`}
            >
                {slices.map((slice) =>
                    slice.isSingle ? (
                        <g key={slice.key}>
                            <circle
                                cx={cx}
                                cy={cy}
                                r={baseR + 2}
                                fill={slice.color}
                            />
                            <text
                                x={cx}
                                y={cy + 4}
                                textAnchor="middle"
                                fontSize="13"
                                fontWeight="700"
                                fill={slice.darkText ? '#102322' : '#FFFFFF'}
                            >
                                100%
                            </text>
                        </g>
                    ) : (
                        <g key={slice.key}>
                            <path
                                d={slice.path}
                                fill={slice.color}
                                stroke="var(--card)"
                                strokeWidth="2.2"
                                strokeLinejoin="round"
                            >
                                <title>
                                    {`${slice.label}: ${numberFmt.format(slice.count)} (${slice.percent}%)`}
                                </title>
                            </path>
                            {slice.fraction >= 0.1 && (
                                <text
                                    x={slice.lx}
                                    y={slice.ly + 4}
                                    textAnchor="middle"
                                    fontSize="11.5"
                                    fontWeight="700"
                                    fill={
                                        slice.darkText ? '#102322' : '#FFFFFF'
                                    }
                                >
                                    {`${slice.percent}%`}
                                </text>
                            )}
                        </g>
                    ),
                )}
            </svg>

            <div className="flex min-w-0 flex-1 flex-col gap-3">
                {segments.map((seg) => {
                    const percent =
                        total > 0 ? Math.round((seg.count / total) * 100) : 0;

                    return (
                        <div key={seg.key} className="flex items-start gap-2.5">
                            <span
                                aria-hidden="true"
                                className="mt-1.5 size-2 shrink-0 rounded-full"
                                style={{ backgroundColor: seg.color }}
                            />
                            <div className="flex min-w-0 flex-col leading-tight">
                                <span className="text-[13px] text-muted-foreground">
                                    {seg.label}
                                </span>
                                <span className="mt-0.5 text-[14px] font-bold text-foreground tabular-nums">
                                    {numberFmt.format(seg.count)}
                                    <span className="ml-1.5 text-[12px] font-normal text-muted-foreground">
                                        {percent}%
                                    </span>
                                </span>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

const RING_COLORS = ['#009C90', '#FAC955', '#44D7C3'];

export function OnTimeReturnRings({ months }: { months: OnTimeMonthItem[] }) {
    const r = 34;
    const circumference = 2 * Math.PI * r;

    return (
        <div className="grid grid-cols-3 gap-2 pt-3">
            {months.map((item, idx) => {
                const value =
                    item.persen !== null
                        ? Math.max(0, Math.min(100, item.persen))
                        : 0;
                const dashOffset = circumference * (1 - value / 100);
                const strokeColor = RING_COLORS[idx % RING_COLORS.length];
                const tooltip =
                    item.total_kembali > 0
                        ? `${item.bulan}: ${item.tepat_waktu} tepat waktu dari ${item.total_kembali} pengembalian (${value}%)`
                        : `${item.bulan}: belum ada pengembalian tercatat`;

                return (
                    <div
                        key={item.bulan}
                        title={tooltip}
                        className="flex flex-col items-center gap-2.5"
                    >
                        <div className="relative flex size-[84px] items-center justify-center sm:size-[88px]">
                            <svg
                                viewBox="0 0 84 84"
                                className="size-full -rotate-90"
                                role="img"
                                aria-label={tooltip}
                            >
                                <circle
                                    cx="42"
                                    cy="42"
                                    r={r}
                                    fill="none"
                                    stroke="var(--internal-track)"
                                    strokeWidth="7"
                                />
                                {item.persen !== null && value > 0 && (
                                    <circle
                                        cx="42"
                                        cy="42"
                                        r={r}
                                        fill="none"
                                        stroke={strokeColor}
                                        strokeWidth="7"
                                        strokeLinecap="round"
                                        strokeDasharray={circumference}
                                        strokeDashoffset={dashOffset}
                                    />
                                )}
                            </svg>
                            <span
                                className={cn(
                                    'absolute text-[16px] font-bold tracking-[-0.02em] tabular-nums',
                                    item.persen === null
                                        ? 'text-muted-foreground'
                                        : 'text-foreground',
                                )}
                            >
                                {item.persen === null ? '—' : `${value}%`}
                            </span>
                        </div>
                        <span className="text-[12px] text-muted-foreground">
                            {item.bulan}
                        </span>
                    </div>
                );
            })}
        </div>
    );
}

function buildSmoothPath(coords: Array<[number, number]>): string {
    if (coords.length === 0) {
        return '';
    }
    let d = `M ${coords[0][0]} ${coords[0][1]}`;
    for (let i = 1; i < coords.length; i += 1) {
        const prev = coords[i - 1];
        const curr = coords[i];
        const midX = (prev[0] + curr[0]) / 2;
        d += ` C ${midX} ${prev[1]}, ${midX} ${curr[1]}, ${curr[0]} ${curr[1]}`;
    }
    return d;
}

export function CirculationAreaChart({
    points,
    hari,
}: {
    points: CirculationPoint[];
    hari: 7 | 30;
}) {
    const gradientIdBase = useId().replace(/:/g, '');
    const [activeIndex, setActiveIndex] = useState<number | null>(null);

    const maxDataValue = points.reduce(
        (acc, p) => Math.max(acc, p.pinjam, p.kembali),
        0,
    );
    const allZero = maxDataValue === 0;
    const rawMax = allZero ? 4 : maxDataValue;
    const step = Math.max(1, Math.ceil(rawMax / 4));
    const yMax = step * 4;

    const viewW = 680;
    const viewH = 200;
    const padLeft = 36;
    const padRight = 18;
    const padTop = 14;
    const padBottom = 28;
    const plotW = viewW - padLeft - padRight;
    const plotH = viewH - padTop - padBottom;
    const baseLineY = padTop + plotH;

    const count = Math.max(1, points.length);
    const dx = count > 1 ? plotW / (count - 1) : 0;

    const pinjamCoords: Array<[number, number]> = points.map((p, i) => [
        padLeft + i * dx,
        baseLineY - (p.pinjam / yMax) * plotH,
    ]);
    const kembaliCoords: Array<[number, number]> = points.map((p, i) => [
        padLeft + i * dx,
        baseLineY - (p.kembali / yMax) * plotH,
    ]);

    const pinjamLine = buildSmoothPath(pinjamCoords);
    const kembaliLine = buildSmoothPath(kembaliCoords);

    const pinjamArea =
        pinjamCoords.length > 1
            ? `${pinjamLine} L ${pinjamCoords[pinjamCoords.length - 1][0]} ${baseLineY} L ${pinjamCoords[0][0]} ${baseLineY} Z`
            : '';
    const kembaliArea =
        kembaliCoords.length > 1
            ? `${kembaliLine} L ${kembaliCoords[kembaliCoords.length - 1][0]} ${baseLineY} L ${kembaliCoords[0][0]} ${baseLineY} Z`
            : '';

    const labelStep = hari === 30 ? 5 : 1;
    const activePoint =
        activeIndex !== null && activeIndex >= 0 && activeIndex < points.length
            ? points[activeIndex]
            : null;
    const activeX =
        activeIndex !== null && points.length > 0
            ? padLeft + activeIndex * dx
            : 0;

    return (
        <div className="relative mt-2 w-full">
            <svg
                viewBox={`0 0 ${viewW} ${viewH}`}
                className="block h-auto w-full overflow-visible"
                role="img"
                aria-label={`Grafik aktivitas sirkulasi ${hari} hari terakhir dalam satuan unit buku`}
                onMouseLeave={() => setActiveIndex(null)}
            >
                <defs>
                    <linearGradient
                        id={`${gradientIdBase}-pinjam`}
                        x1="0"
                        y1="0"
                        x2="0"
                        y2="1"
                    >
                        <stop
                            offset="0%"
                            stopColor="#009C90"
                            stopOpacity="0.28"
                        />
                        <stop
                            offset="100%"
                            stopColor="#009C90"
                            stopOpacity="0.015"
                        />
                    </linearGradient>
                    <linearGradient
                        id={`${gradientIdBase}-kembali`}
                        x1="0"
                        y1="0"
                        x2="0"
                        y2="1"
                    >
                        <stop
                            offset="0%"
                            stopColor="#44D7C3"
                            stopOpacity="0.28"
                        />
                        <stop
                            offset="100%"
                            stopColor="#44D7C3"
                            stopOpacity="0.015"
                        />
                    </linearGradient>
                </defs>

                {[0, 1, 2, 3, 4].map((tick) => {
                    const y = baseLineY - (tick * plotH) / 4;
                    const value = tick * step;

                    return (
                        <g key={tick}>
                            <line
                                x1={padLeft}
                                x2={viewW - padRight}
                                y1={y}
                                y2={y}
                                stroke="var(--border)"
                                strokeWidth="1"
                                strokeDasharray="3 4"
                            />
                            <text
                                x={padLeft - 8}
                                y={y + 3.5}
                                textAnchor="end"
                                fontSize="11"
                                fill="var(--muted-foreground)"
                            >
                                {value}
                            </text>
                        </g>
                    );
                })}

                {!allZero && (
                    <>
                        {pinjamArea && (
                            <path
                                d={pinjamArea}
                                fill={`url(#${gradientIdBase}-pinjam)`}
                            />
                        )}
                        {kembaliArea && (
                            <path
                                d={kembaliArea}
                                fill={`url(#${gradientIdBase}-kembali)`}
                            />
                        )}
                        <path
                            d={pinjamLine}
                            fill="none"
                            stroke="#009C90"
                            strokeWidth="2.8"
                            strokeLinecap="round"
                        />
                        <path
                            d={kembaliLine}
                            fill="none"
                            stroke="#31CDB9"
                            strokeWidth="2.8"
                            strokeLinecap="round"
                        />
                    </>
                )}

                {activePoint && !allZero && (
                    <line
                        x1={activeX}
                        x2={activeX}
                        y1={padTop}
                        y2={baseLineY}
                        stroke="#009C90"
                        strokeOpacity="0.35"
                        strokeDasharray="3 3"
                    />
                )}

                {points.map((point, idx) => {
                    const showTick =
                        idx === points.length - 1 || idx % labelStep === 0;
                    const x = padLeft + idx * dx;
                    const py = pinjamCoords[idx][1];
                    const ky = kembaliCoords[idx][1];
                    const isActive = activeIndex === idx;

                    return (
                        <g key={point.tanggal}>
                            {showTick && (
                                <text
                                    x={x}
                                    y={viewH - 6}
                                    textAnchor={
                                        idx === 0
                                            ? 'start'
                                            : idx === points.length - 1
                                              ? 'end'
                                              : 'middle'
                                    }
                                    fontSize="11"
                                    fill="var(--muted-foreground)"
                                >
                                    {point.label}
                                </text>
                            )}
                            {!allZero &&
                                (hari === 7 || showTick || isActive) && (
                                    <>
                                        <circle
                                            cx={x}
                                            cy={py}
                                            r={isActive ? 5.5 : 4}
                                            fill="#009C90"
                                        />
                                        <circle
                                            cx={x}
                                            cy={py}
                                            r={2}
                                            fill="var(--card)"
                                        />
                                        <circle
                                            cx={x}
                                            cy={ky}
                                            r={isActive ? 5.5 : 4}
                                            fill="#31CDB9"
                                        />
                                        <circle
                                            cx={x}
                                            cy={ky}
                                            r={2}
                                            fill="var(--card)"
                                        />
                                    </>
                                )}
                            <rect
                                x={x - Math.max(8, dx / 2)}
                                y={padTop}
                                width={Math.max(16, dx)}
                                height={plotH}
                                fill="transparent"
                                tabIndex={0}
                                role="button"
                                aria-label={`${point.label}: ${point.pinjam} unit dipinjam, ${point.kembali} unit kembali`}
                                onMouseEnter={() => setActiveIndex(idx)}
                                onFocus={() => setActiveIndex(idx)}
                                onBlur={() => setActiveIndex(null)}
                            />
                        </g>
                    );
                })}
            </svg>

            {allZero && (
                <div className="pointer-events-none absolute inset-x-0 top-1/2 flex -translate-y-1/2 justify-center px-4 pb-5">
                    <span className="rounded-full bg-card/95 px-4 py-1.5 text-[13px] font-medium text-muted-foreground shadow-xs ring-1 ring-border">
                        Belum ada aktivitas sirkulasi pada periode ini.
                    </span>
                </div>
            )}

            {activePoint && !allZero && (
                <div
                    role="status"
                    className="pointer-events-none absolute top-0 right-2 rounded-[12px] bg-popover px-3 py-2 text-[12px] text-popover-foreground shadow-md ring-1 ring-border"
                >
                    <p className="font-bold">{activePoint.label}</p>
                    <p className="text-muted-foreground tabular-nums">
                        {`${activePoint.pinjam} unit dipinjam · ${activePoint.kembali} unit kembali`}
                    </p>
                </div>
            )}
        </div>
    );
}
