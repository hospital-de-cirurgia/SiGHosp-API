<div class="report-header-frame">
<table class="report-header" @if (!empty($header_bg)) style="background-image: url('{{ $header_bg }}');" @endif>
    <tr>
        <td class="logo-cell">
            @if (!empty($logo))
                <img class="logo" src="{{ $logo }}" alt="Hospital Cirurgia">
            @endif
        </td>
        <td class="copy-cell">
            <div class="report-title">{{ $dashboard }}</div>
            <div class="report-subtitle">{{ $subtitle }}</div>
        </td>
    </tr>
</table>
</div>
