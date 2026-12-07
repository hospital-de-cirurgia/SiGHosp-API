<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $dashboard }} — {{ $tab_name }} {{ $period_label }}</title>
    <style>
        @page { size: A4 portrait; margin: 6mm 8mm; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            padding: 0 4px;
            background: #ffffff;
            color: #141a2e;
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            line-height: 1.25;
        }

        .report-header-frame { padding: 0; }
        .report-header {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
            background-color: #1a2547;
            background-size: 100% 100%;
            border-radius: 12px;
        }
        .report-header td { padding: 9px 16px; vertical-align: middle; }
        .report-header .logo-cell { width: 150px; }
        .report-header img.logo { height: 26px; width: auto; display: block; }
        .report-header .copy-cell { text-align: right; }
        .report-title { color: #ffffff; font-size: 14px; font-weight: 700; letter-spacing: -0.2px; }
        .report-subtitle { color: #b5bdd0; font-size: 9.5px; margin-top: 2px; }

        .kpi {
            background: #f9fbff;
            border: 1px solid #dde3ef;
            border-radius: 10px;
            padding: 7px 10px 6px;
            margin-bottom: 6px;
        }
        .kpi-head { width: 100%; border-collapse: collapse; }
        .kpi-head td { vertical-align: middle; }
        .kpi-title { color: #141a2e; font-size: 12px; font-weight: 700; }
        .kpi-period { color: #5f677a; font-size: 9px; margin-top: 1px; }
        .kpi-value { color: #141a2e; font-size: 22px; font-weight: 700; text-align: right; letter-spacing: -0.4px; }
        .tiles { width: 100%; border-collapse: separate; border-spacing: 0; table-layout: fixed; margin-top: 6px; }
        .tiles td { width: 32%; border-radius: 8px; padding: 5px 8px; vertical-align: top; }
        .tiles td.tile-gap { width: 2%; padding: 0; }
        .tile-label { color: #141a2e; font-size: 9px; font-weight: 700; }
        .tile-value { font-size: 14px; font-weight: 700; margin-top: 2px; }
        .tile-hint { color: #5f677a; font-size: 8.5px; margin-top: 0; }
        .tile-ok { background: #e6f5ee; }
        .tile-ok .tile-value { color: #1f8a5b; }
        .tile-danger { background: #fdecea; }
        .tile-danger .tile-value { color: #c0392b; }
        .tile-neutral { background: #eef1f8; }
        .tile-neutral .tile-value { color: #5f677a; }

        .goal {
            background: #f9fbff;
            border: 1px solid #dde3ef;
            border-top-width: 3px;
            border-radius: 10px;
            padding: 5px 10px 4px;
            margin-bottom: 5px;
            page-break-inside: avoid;
        }
        .goal-head { width: 100%; border-collapse: collapse; margin-bottom: 2px; }
        .goal-head td { vertical-align: middle; }
        .goal-badge { width: 26px; }
        .goal-badge img { width: 20px; height: 20px; display: block; }
        .goal-title { color: #141a2e; font-size: 10px; font-weight: 700; }
        .goal-meta { color: #5f677a; font-size: 7.5px; margin-top: 1px; }
        .goal-side { text-align: right; width: 210px; white-space: nowrap; }
        .goal-value { display: inline-block; font-size: 13px; font-weight: 700; margin-left: 6px; vertical-align: middle; }

        .flag {
            display: inline-block;
            font-size: 7.5px;
            font-weight: 700;
            padding: 1px 6px;
            border-radius: 999px;
            vertical-align: middle;
        }
        .flag-met, .flag-excellence { background: #e6f5ee; color: #17704a; }
        .flag-minimum { background: #fff4e0; color: #8a5200; }
        .flag-below { background: #fdecea; color: #c0392b; }

        .chart { width: 100%; border-collapse: collapse; }
        .chart td { vertical-align: top; }
        .axis { width: 24px; }
        .axis-scale { position: relative; }
        .axis-row { position: absolute; right: 4px; color: #5f677a; font-size: 6px; line-height: 8px; margin-top: -4px; }
        .columns { border-collapse: collapse; table-layout: fixed; margin: 0 auto; }
        .columns td { padding: 0; vertical-align: top; }
        .track { position: relative; }
        .grid { position: absolute; left: 0; right: 0; border-top: 1px dashed #dde3ef; }
        .grid-base { border-top: 1px solid #a9b0c0; }
        .bar { position: absolute; bottom: 0; border-radius: 3px 3px 0 0; }
        .bar-value { position: absolute; left: -2px; right: -2px; font-size: 6px; font-weight: 700; text-align: center; white-space: nowrap; }
        .name { color: #3b4256; font-size: 5.5px; text-align: center; padding: 1px 1px 0; line-height: 1.1; word-wrap: break-word; }

        .empty {
            background: #f9fbff;
            border: 1px solid #dde3ef;
            border-radius: 14px;
            padding: 24px;
            text-align: center;
        }
        .empty-title { color: #141a2e; font-size: 13px; font-weight: 700; }
        .empty-hint { color: #5f677a; font-size: 11px; margin-top: 4px; }
    </style>
</head>
<body>
@php
    $plot = 46;
    $head = 8;
    $ticks = [100, 50, 0];
    $gap = 4;
@endphp
@include('dashboards::pdf.partials.report-header', ['subtitle' => $tab_name.' · '.$period_label])

<div class="kpi">
    <table class="kpi-head">
        <tr>
            <td>
                <div class="kpi-title">Conformidade geral</div>
                <div class="kpi-period">{{ $period_label }}</div>
            </td>
            <td class="kpi-value">{{ $kpi['rate_label'] }}</td>
        </tr>
    </table>
    <table class="tiles">
        <tr>
            <td class="tile-ok">
                <div class="tile-label">Conformes</div>
                <div class="tile-value">{{ $kpi['yes'] }}</div>
                <div class="tile-hint">{{ $kpi['yes_share'] }}</div>
            </td>
            <td class="tile-gap"></td>
            <td class="tile-danger">
                <div class="tile-label">Não conformes</div>
                <div class="tile-value">{{ $kpi['no'] }}</div>
                <div class="tile-hint">{{ $kpi['no_share'] }}</div>
            </td>
            <td class="tile-gap"></td>
            <td class="tile-neutral">
                <div class="tile-label">Avaliações</div>
                <div class="tile-value">{{ $kpi['evaluations'] }}</div>
                <div class="tile-hint">no período</div>
            </td>
        </tr>
    </table>
</div>

@if (! $has_data)
    <div class="empty">
        <div class="empty-title">Sem avaliações no período</div>
        <div class="empty-hint">Escolha outro período para ver a conformidade das metas.</div>
    </div>
@else
    @foreach ($goals as $goal)
        <div class="goal" style="border-top-color: {{ $goal['color']['ink'] }};">
            <table class="goal-head">
                <tr>
                    <td class="goal-badge"><img src="{{ $goal['diamond'] }}" width="20" height="20" alt=""></td>
                    <td>
                        <div class="goal-title">{{ $goal['title'] }}</div>
                        <div class="goal-meta">{{ $goal['meta'] }} · {{ $goal['foot'] }}</div>
                    </td>
                    <td class="goal-side">
                        @if (! empty($goal['flag']))
                            <span class="flag flag-{{ $goal['standing'] }}">{{ $goal['flag'] }}</span>
                        @endif
                        <span class="goal-value" style="color: {{ $goal['color']['ink'] }};">{{ $goal['rate_label'] }}</span>
                    </td>
                </tr>
            </table>

            @foreach ($goal['rows'] as $row)
                <table class="chart">
                    <tr>
                        <td class="axis">
                            <div class="axis-scale" style="height: {{ $head + $plot }}px;">
                                @foreach ($ticks as $tick)
                                    <div class="axis-row" style="top: {{ $head + $plot * (1 - $tick / 100) }}px;">{{ $tick }}%</div>
                                @endforeach
                            </div>
                        </td>
                        <td>
                            @php $cell = $row['width'] + $gap; @endphp
                            <table class="columns" style="width: {{ $cell * count($row['columns']) }}px;">
                                <tr>
                                    @foreach ($row['columns'] as $sector)
                                        @php $height = max(2, (int) round(($sector['rate'] / 100) * $plot)); @endphp
                                        <td style="width: {{ $cell }}px;">
                                            <div class="track" style="height: {{ $head + $plot }}px;">
                                                @foreach ($ticks as $tick)
                                                    <div class="grid {{ $tick === 0 ? 'grid-base' : '' }}" style="top: {{ $head + $plot * (1 - $tick / 100) }}px;"></div>
                                                @endforeach
                                                <div class="bar" style="left: {{ $gap / 2 }}px; right: {{ $gap / 2 }}px; height: {{ $height }}px; background: {{ $goal['color']['bar'] }};"></div>
                                                <div class="bar-value" style="bottom: {{ $height + 1 }}px; color: {{ $goal['color']['ink'] }};">{{ $sector['rate_label'] }}</div>
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                                <tr>
                                    @foreach ($row['columns'] as $sector)
                                        <td class="name">{{ $sector['name'] }}</td>
                                    @endforeach
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            @endforeach
        </div>
    @endforeach
@endif
</body>
</html>
