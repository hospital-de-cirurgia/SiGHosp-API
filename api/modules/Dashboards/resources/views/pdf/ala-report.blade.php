<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $dashboard }} — Alas {{ $month_label }}</title>
    <style>
        @page { margin: 11mm 9mm 11mm 9mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: #f4f6f9;
            color: #141a2e;
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
            line-height: 1.3;
        }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }

        .page-meta {
            color: #5f677a;
            font-size: 10px;
            margin-bottom: 8px;
        }
        .page-meta strong { color: #141a2e; font-weight: 700; }

        .top { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin-bottom: 12px; }
        .top td { vertical-align: top; }
        .history-cell { width: 64%; }
        .hero-cell { width: 36%; }

        .card {
            background: #ffffff;
            border: 1px solid #dde3ef;
            border-radius: 14px;
            padding: 12px;
        }
        .card-title {
            color: #141a2e;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.7px;
            text-transform: uppercase;
        }
        .card-hint {
            color: #5f677a;
            font-size: 10px;
            margin: 2px 0 10px;
        }

        .hero {
            background: #121a33;
            border-radius: 18px;
            padding: 16px 12px 14px;
            text-align: center;
            color: #ffffff;
        }
        .hero-kicker {
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 6px;
        }
        .hero-month { font-size: 22px; font-weight: 800; }
        .hero-value {
            color: #ff8a3d;
            font-size: 36px;
            font-weight: 800;
            line-height: 1.05;
            margin: 4px 0 6px;
        }
        .hero-scope {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.6px;
            text-transform: uppercase;
        }
        .hero-meta {
            color: rgba(255,255,255,0.62);
            font-size: 10px;
            margin-top: 6px;
        }

        .chart { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .axis { width: 26px; vertical-align: top; }
        .axis-row {
            height: 24px;
            color: #5f677a;
            font-size: 8px;
            font-weight: 600;
            text-align: right;
            padding-right: 3px;
            line-height: 24px;
        }
        .axis-row:last-child { height: 12px; line-height: 12px; }
        .plot-cell { vertical-align: bottom; padding: 0 1px; }
        .col-value {
            color: #3b4256;
            font-size: 8px;
            font-weight: 600;
            text-align: center;
            margin-bottom: 2px;
            white-space: nowrap;
        }
        .col-value-empty { color: #a9b0c0; }
        .bar-track {
            height: 120px;
            position: relative;
            border-bottom: 1px solid #a9b0c0;
        }
        .bar-fill {
            position: absolute;
            left: 14%;
            right: 14%;
            bottom: 0;
            background: #3b6fd8;
            border-radius: 3px 3px 0 0;
        }
        .col-label {
            color: #141a2e;
            font-size: 9px;
            font-weight: 700;
            text-align: center;
            margin-top: 4px;
        }

        .section-title {
            color: #141a2e;
            font-size: 13px;
            font-weight: 700;
            margin: 4px 0 8px;
        }

        /* GoalBadge — mesmo card da aba Alas */
        .goals { width: 100%; border-collapse: separate; border-spacing: 8px; }
        .goals td { width: 33.33%; vertical-align: top; }
        .badge {
            background: #ffffff;
            border: 1.5px solid #e8edf6;
            border-radius: 14px;
            padding: 14px 6px 10px;
            text-align: center;
        }
        .badge img.diamond {
            width: 42px;
            height: 42px;
            display: block;
            margin: 0 auto 10px;
        }
        .badge-value {
            font-size: 18px;
            font-weight: 800;
            line-height: 1.1;
        }
        .badge-label {
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.45px;
            margin-top: 2px;
        }
        .badge-target {
            color: #5f677a;
            font-size: 8px;
            font-weight: 600;
            margin-top: 2px;
        }
        .badge-flag { margin-top: 5px; }

        .flag {
            display: inline-block;
            font-size: 9px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 999px;
        }
        .flag-met, .flag-excellence { background: #e6f5ee; color: #1f8a5b; }
        .flag-minimum { background: #fff4e0; color: #8a5200; }
        .flag-below { background: #fdecea; color: #c0392b; }

        .empty { color: #5f677a; font-size: 11px; }
    </style>
</head>
<body>
@php
    $ticks = [100, 80, 60, 40, 20, 0];
    $plotHeight = 120;
@endphp
@forelse ($pages as $page)
    <div class="page">
        <p class="page-meta">
            <strong>{{ $dashboard }}</strong>
            · {{ $page['sector_name'] }}
            · {{ $page['month_label'] }}
        </p>

        <table class="top">
            <tr>
                <td class="history-cell">
                    <div class="card">
                        <div class="card-title">Histórico dos {{ $page['months'] }} meses</div>
                        <div class="card-hint">{{ $page['sector_name'] }} · Todas as metas</div>
                        <table class="chart">
                            <tr>
                                <td class="axis">
                                    @foreach ($ticks as $tick)
                                        <div class="axis-row">{{ $tick }}%</div>
                                    @endforeach
                                </td>
                                @foreach ($page['history'] as $point)
                                    @php
                                        $rate = $point['rate'];
                                        $height = $rate === null ? 0 : max(3, (int) round(($rate / 100) * $plotHeight));
                                    @endphp
                                    <td class="plot-cell">
                                        <div class="col-value {{ $rate === null ? 'col-value-empty' : '' }}">
                                            {{ $rate === null ? '—' : number_format($rate, 1, ',', '.').'%' }}
                                        </div>
                                        <div class="bar-track">
                                            @if ($height > 0)
                                                <div class="bar-fill" style="height: {{ $height }}px;"></div>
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
                        <div class="hero-meta">
                            Todas as metas · {{ $page['evaluations_label'] }}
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
                                <div class="badge">
                                    <img class="diamond" src="{{ $goal['diamond'] }}" width="42" height="42" alt="">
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
        <p class="page-meta"><strong>{{ $dashboard }}</strong> · {{ $month_label }}</p>
        <p class="empty">Nenhuma ala no escopo deste relatório.</p>
    </div>
@endforelse
</body>
</html>
