<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $dashboard }} — Alas {{ $month_label }}</title>
    <style>
        @page { size: A4 landscape; margin: 9mm 10mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { padding: 8px 24px;
            background: #ffffff;
            color: #141a2e;
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            line-height: 1.3;
        }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }

        .report-header-frame { padding: 0 8px; }
        .report-header {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            background-color: #1a2547;
            background-size: 100% 100%;
            border-radius: 12px;
        }
        .report-header td { padding: 12px 18px; vertical-align: middle; }
        .report-header .logo-cell { width: 170px; }
        .report-header img.logo { height: 32px; width: auto; display: block; }
        .report-header .copy-cell { text-align: right; }
        .report-title { color: #ffffff; font-size: 17px; font-weight: 700; letter-spacing: -0.2px; }
        .report-subtitle { color: #b5bdd0; font-size: 11px; margin-top: 3px; }

        .top { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin-bottom: 6px; }
        .top td { vertical-align: top; }
        .history-cell { width: 64%; }
        .hero-cell { width: 36%; }

        .card {
            background: #ffffff;
            border: 1px solid #dce3ed;
            border-radius: 12px;
            padding: 12px 14px;
        }
        .card-title {
            color: #141a2e;
            font-size: 13px;
            font-weight: 700;
        }
        .card-hint {
            color: #5f677a;
            font-size: 11px;
            margin: 2px 0 10px;
        }

        .hero {
            background: #121a33;
            border-radius: 12px;
            padding: 12px 20px;
            text-align: center;
            color: #ffffff;
        }
        .hero-kicker {
            font-size: 11px;
            font-weight: 700;
            color: #d6deed;
            margin-bottom: 6px;
        }
        .hero-month { font-size: 16px; font-weight: 700; margin-top: 4px; }
        .hero-value {
            color: #ff8a3d;
            font-size: 46px;
            font-weight: 700;
            line-height: 1.05;
            margin: 4px 0 6px;
        }
        .hero-scope {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }
        .hero-meta {
            color: #d6deed;
            font-size: 11px;
            margin-top: 8px; padding-top: 8px; border-top: 1px solid #3c486b;
        }
        .hero-flag { margin-top: 6px; }

        .chart { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .axis { width: 32px; vertical-align: top; padding-top: 18px; }
        .axis-scale { height: 100px; position: relative; }
        .axis-row { position: absolute; right: 6px; color: #5f677a; font-size: 9px; line-height: 10px; margin-top: -5px; }
        .plot-cell { vertical-align: top; padding-top: 18px; }
        .col-value { position: absolute; top: -17px; width: 100%; color: #3b4256; font-size: 10px; font-weight: 700; text-align: center; white-space: nowrap; }
        .col-value-empty { color: #5f677a; }
        .bar-track {
            height: 100px;
            position: relative;
            border-bottom: 1px solid #ccd5e3;
        }
        .bar-fill {
            position: absolute;
            left: 25%;
            right: 25%;
            bottom: 0;
            border-radius: 5px 5px 0 0;
        }
        .grid-line { position: absolute; left: 0; right: 0; border-top: 1px solid #edf0f5; }
        .col-label {
            color: #141a2e;
            font-size: 10px;
            font-weight: 700;
            text-align: center;
            margin-top: 4px;
        }

        .section-title {
            color: #141a2e;
            font-size: 13px;
            font-weight: 700;
            margin: 4px 8px 6px;
        }

        /* Preserve the three-column order of the dashboard goals. */
        .goals { width: 100%; border-collapse: separate; border-spacing: 8px 4px; }
        .goals tr { page-break-inside: avoid; }
        .goals td { width: 33.33%; vertical-align: top; }
        .badge {
            background: transparent;
            border: 1.5px solid transparent;
            border-radius: 12px;
            padding: 4px 12px;
            text-align: center;
        }
        .badge-selected { background: #e8ecf6; border-color: #25335d; }
        .badge img.diamond {
            width: 32px;
            height: 32px;
            display: block;
            margin: 0 auto 2px;
        }
        .badge-value {
            font-size: 20px;
            font-weight: 700;
            line-height: 1.1;
        }
        .badge-label {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.45px;
            margin-top: 2px;
        }
        .badge-target {
            color: #5f677a;
            font-size: 10px;
            font-weight: 400;
            margin-top: 2px;
        }
        .badge-flag { margin-top: 3px; }

        .flag {
            display: inline-block;
            font-size: 10px;
            font-weight: 700;
            padding: 1px 7px;
            border-radius: 999px;
        }
        .flag-met, .flag-excellence { background: #e6f5ee; color: #17704a; }
        .flag-minimum { background: #fff4e0; color: #8a5200; }
        .flag-below { background: #fdecea; color: #c0392b; }

        .empty { color: #5f677a; font-size: 11px; }
        .notice {
            background: #fff4e0;
            border: 1px solid #f2d39b;
            border-radius: 8px;
            color: #8a5200;
            font-size: 11px;
            font-weight: 700;
            margin: 0 8px 8px;
            padding: 6px 10px;
        }
    </style>
</head>
<body>
@php
    $ticks = [100, 80, 60, 40, 20, 0];
    $plotHeight = 100;
@endphp
@forelse ($pages as $page)
    @php
        $points = array_slice($page['history'], -2);
        $compact = count($points) < 4;
        $count = count($points);
    @endphp
    <div class="page">
        @include('dashboards::pdf.partials.report-header', ['subtitle' => $page['sector_name'].' · '.$page['scope_label'].' · '.$page['month_label']])
        @if ($page['current']['rate'] === null)
            <p class="notice">Sem avaliações em {{ $page['month_label'] }} até agora. O histórico mostra os meses anteriores.</p>
        @endif

        <table class="top">
            <tr>
                <td class="history-cell">
                    <div class="card">
                        <div class="card-title">
                            @if ($compact)
                                {{ $count === 1 ? 'Último mês' : "Últimos {$count} meses" }}
                            @else
                                Histórico dos {{ $count }} meses
                            @endif
                        </div>
                        <div class="card-hint">{{ $page['sector_name'] }} · {{ $page['scope_label'] }}</div>
                            <table class="chart">
                                <tr>
                                    <td class="axis">
                                        <div class="axis-scale">
                                            @foreach ($ticks as $tick)
                                                <div class="axis-row" style="top: {{ 100 - $tick }}%;">{{ $tick }}%</div>
                                            @endforeach
                                        </div>
                                    </td>
                                    @foreach ($points as $point)
                                        @php
                                            $rate = $point['rate'];
                                            $height = $rate === null ? 0 : max(0, min($plotHeight, (int) round(($rate / 100) * $plotHeight)));
                                        @endphp
                                        <td class="plot-cell">
                                            <div class="bar-track">
                                                @foreach ([20, 40, 60, 80, 100] as $grid)
                                                    <div class="grid-line" style="bottom: {{ $grid }}%;"></div>
                                                @endforeach
                                                <div class="col-value {{ $rate === null ? 'col-value-empty' : '' }}">{{ $point['rate_label'] }}</div>
                                                @if ($height > 0)
                                                    <div class="bar-fill" style="height: {{ $height }}px; background: {{ $loop->last ? $page['bar_current'] : $page['bar_past'] }};"></div>
                                                @endif
                                            </div>
                                            <div class="col-label">{{ $point['label'] }}</div>
                                        </td>
                                    @endforeach
                                </tr>
                            </table>
                    </div>
                </td>
                <td class="hero-cell">
                    <div class="hero">
                        <div class="hero-kicker">Percentual de conformidade alcançada</div>
                        <div class="hero-month">{{ $page['month_label'] }}</div>
                        <div class="hero-value">{{ $page['current']['rate_label'] }}</div>
                        <div class="hero-scope">{{ mb_strtoupper($page['sector_name'], 'UTF-8') }}</div>
                        @if (!empty($page['scope_flag']))
                            <div class="hero-flag">
                                <span class="flag flag-{{ $page['scope_standing'] }}">{{ $page['scope_flag'] }}</span>
                            </div>
                        @endif
                        <div class="hero-meta">
                            {{ $page['scope_label'] }} · {{ $page['evaluations_label'] }}
                            {{ $page['evaluations'] === 1 ? 'avaliação' : 'avaliações' }}
                        </div>
                    </div>
                </td>
            </tr>
        </table>

        <div class="section-title">Metas no mês</div>
        @if (count($page['goals']) === 0)
            <p class="empty">Sem respostas avaliáveis neste mês.</p>
        @else
            <table class="goals">
                @foreach (array_chunk($page['goals'], 3) as $row)
                    <tr>
                        @foreach ($row as $goal)
                            <td>
                                <div class="badge {{ !empty($goal['selected']) ? 'badge-selected' : '' }}">
                                    <img class="diamond" src="{{ $goal['diamond'] }}" width="32" height="32" alt="">
                                    <div class="badge-value" style="color: {{ $goal['color']['ink'] }};">{{ $goal['rate_label'] }}</div>
                                    <div class="badge-label" style="color: {{ $goal['color']['ink'] }};">{{ $goal['short_upper'] }}</div>
                                    @if (!empty($goal['target_label']))
                                        <div class="badge-target">{{ $goal['target_label'] }}</div>
                                    @endif
                                    @if (!empty($goal['standing_label']))
                                        <div class="badge-flag">
                                            <span class="flag flag-{{ $goal['standing'] }}">{{ $goal['standing_label'] }}</span>
                                        </div>
                                    @endif
                                </div>
                            </td>
                        @endforeach
                        @for ($i = count($row); $i < 3; $i++)
                            <td></td>
                        @endfor
                    </tr>
                @endforeach
            </table>
        @endif
    </div>
@empty
    <div class="page">
        @include('dashboards::pdf.partials.report-header', ['subtitle' => $month_label])
        <p class="empty">Nenhum setor com avaliações nos últimos {{ $months }} meses.</p>
    </div>
@endforelse
</body>
</html>
