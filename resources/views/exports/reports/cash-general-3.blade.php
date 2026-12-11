@extends('exports.layout')

@php
    // Montos en azul (#0000FF) y egresos/rótulos en rojo (#FF0000) del legacy (<font color=blue|red>), no el celeste/rojo del tema. 25/09
    $hd = 'bgcolor="#2874A6" style="color:white;text-align:center;"';
    $cell = 'style="border-style:dotted solid dotted solid;"';
    $cellc = 'style="border-style:dotted solid dotted solid;text-align:center;"';
    $cellr = 'style="border-style:dotted solid dotted solid;text-align:right;"';
    $blue = 'color:#0000FF;';
    $red = 'color:#FF0000;';
    // Filas TOTAL / SALDO / total general: borde en TODAS las celdas, también las
    // vacías (antes los <td></td> iban sin borde), y punteado como el resto del
    // Excel y como todos los Excel del legacy (25/09).
    $sol = $cellc;
    $solr = $cellr;
@endphp

@section('content')
    <center><font color="red"><b>REPORTE GENERAL CAJA 3</b></font></center>
    <table border="1" cellspacing="0">
        <thead>
            <tr>
                <th {!! $hd !!} width="40">N&deg;</th>
                <th {!! $hd !!} width="90">FECHA</th>
                <th {!! $hd !!} width="200">DESCRIP.</th>
                <th {!! $hd !!} width="160">DETALLES</th>
                <th {!! $hd !!} width="100">INGRESO</th>
                <th {!! $hd !!} width="100">EGRESO</th>
            </tr>
        </thead>
        <tbody>
            @forelse($report['days'] as $day)
                @foreach($day['items'] as $item)
                    <tr>
                        <td {!! $cellc !!}><b>{{ $item['n'] }}</b></td>
                        <td {!! $cellc !!}><b>{{ $item['fecha'] }}</b></td>
                        <td {!! $cell !!}>{{ $item['cliente'] }}</td>
                        <td {!! $cell !!}>{{ $item['detalle'] }}</td>
                        <td class="num" {!! $cellr !!}>@if($item['ingreso'] > 0)<font color="#0000FF">{{ number_format($item['ingreso'], 2, '.', '') }}</font>@endif</td>
                        <td class="num" {!! $cellr !!}>@if($item['egreso'] > 0)<font color="#FF0000">{{ number_format($item['egreso'], 2, '.', '') }}</font>@endif</td>
                    </tr>
                @endforeach
                {{-- TOTAL y SALDO en celeste #CEE7FF, como el legacy (el TOTAL iba en gris). --}}
                <tr bgcolor="#CEE7FF">
                    <td {!! $sol !!}></td><td {!! $sol !!}></td><td {!! $sol !!}></td>
                    <td {!! $sol !!}><b>TOTAL</b></td>
                    <td class="num-izq" {!! $solr !!}><b><font color="#0000FF">{{ number_format($day['total_ingreso'], 2, '.', '') }}</font></b></td>
                    <td class="num-izq" {!! $solr !!}><b><font color="#FF0000">{{ number_format($day['total_egreso'], 2, '.', '') }}</font></b></td>
                </tr>
                <tr bgcolor="#CEE7FF">
                    <td {!! $sol !!}></td><td {!! $sol !!}></td><td {!! $sol !!}></td>
                    <td {!! $sol !!}><b>SALDO <font color="#FF0000">FINAL-INICIAL</font></b></td>
                    <td class="num-izq" {!! $solr !!}><b><font color="#0000FF">{{ number_format($day['saldo'], 2, '.', '') }}</font></b></td>
                    <td {!! $sol !!}></td>
                </tr>
                {{-- La utilidad solo de ese día, como en la pantalla (11/12/2026); el saldo de arriba es acumulado. --}}
                <tr bgcolor="#E2F5E9">
                    <td {!! $sol !!}></td><td {!! $sol !!}></td><td {!! $sol !!}></td>
                    <td {!! $sol !!}><b>UTILIDAD <font color="#FF0000">DEL DÍA</font></b></td>
                    <td class="num-izq" {!! $solr !!}><b><font color="{{ $day['utilidad_dia'] < 0 ? '#FF0000' : '#0000FF' }}">{{ number_format($day['utilidad_dia'], 2, '.', '') }}</font></b></td>
                    <td {!! $sol !!}></td>
                </tr>
            @empty
                <tr><td colspan="6" {!! $cellc !!}>Sin movimientos para el periodo seleccionado</td></tr>
            @endforelse

            @if(count($report['days']) > 0)
                <tr bgcolor="#CEE7FF">
                    <td {!! $sol !!} colspan="4"><b>REPORTE GENERAL <font color="#FF0000">CAJA 3 - </font>TOTAL <font color="#FF0000">GENERAL</font></b></td>
                    <td class="num-izq" {!! $solr !!}><b><font color="#0000FF">{{ number_format($report['total_ingresos'], 2, '.', '') }}</font></b></td>
                    <td class="num-izq" {!! $solr !!}><b><font color="#FF0000">{{ number_format($report['total_egresos'], 2, '.', '') }}</font></b></td>
                </tr>
            @endif
        </tbody>
    </table>

    @if(count($report['days']) > 0)
        <br>
        <center><b>RESUMEN DE INGRESOS</b></center>
        <table border="1" cellspacing="0">
            <thead>
                <tr>
                    <th {!! $hd !!} width="40">N&deg;</th>
                    <th {!! $hd !!} colspan="2" width="240">Conceptos</th>
                    <th {!! $hd !!} colspan="2" width="200">Monto</th>
                </tr>
            </thead>
            <tbody>
                @php $sCount = 0; $advisorCount = count($report['by_advisor']); $advisorIdx = 0; @endphp
                <tr>
                    <td {!! $cellc !!}><b>{{ ++$sCount }}</b></td>
                    <td {!! $cell !!}><b>INTERES</b></td>
                    <td {!! $cellr !!}><font color="#0000FF">0.00</font></td>
                    <td class="num" {!! $cellr !!}><font color="#0000FF">{{ number_format($report['total_interes'], 2, '.', '') }}</font></td>
                    <td class="num" {!! $cellr !!} rowspan="4">{{ number_format($report['total_interes'] + $report['total_mora'] + $report['total_mora_acum'] + $report['total_excedente'], 2, '.', '') }}</td>
                </tr>
                {{-- El excedente va en segundo lugar, como en la pantalla (11/12/2026). --}}
                <tr>
                    <td {!! $cellc !!}><b>{{ ++$sCount }}</b></td>
                    <td {!! $cell !!}><b>EXCEDENTE</b></td>
                    <td {!! $cellr !!}><font color="#0000FF">0.00</font></td>
                    <td class="num" {!! $cellr !!}><font color="#0000FF">{{ number_format($report['total_excedente'], 2, '.', '') }}</font></td>
                </tr>
                <tr>
                    <td {!! $cellc !!}><b>{{ ++$sCount }}</b></td>
                    <td {!! $cell !!}><b>MORA</b></td>
                    <td {!! $cellr !!}><font color="#0000FF">0.00</font></td>
                    <td class="num" {!! $cellr !!}><font color="#0000FF">{{ number_format($report['total_mora'], 2, '.', '') }}</font></td>
                </tr>
                {{-- Mora acumulada (cobrada al cancelar): como en la pantalla. Faltaba aquí y el subtotal no la contaba (04/12/2026). --}}
                <tr>
                    <td {!! $cellc !!}><b>{{ ++$sCount }}</b></td>
                    <td {!! $cell !!}><b>MORA ACUMULADA</b></td>
                    <td {!! $cellr !!}><font color="#b8860b">0.00</font></td>
                    <td class="num" {!! $cellr !!}><font color="#b8860b">{{ number_format($report['total_mora_acum'], 2, '.', '') }}</font></td>
                </tr>
                @foreach($report['by_advisor'] as $row)
                    @php $advisorIdx++; @endphp
                    <tr>
                        <td {!! $cellc !!}><b>{{ ++$sCount }}</b></td>
                        <td {!! $cell !!}><b>{{ trim(($row->aa ?? '') . ' ' . ($row->asesores ?? '')) }}</b></td>
                        <td class="num" {!! $cellr !!}><font color="#0000FF">{{ number_format($row->tm ?? 0, 2, '.', '') }}</font></td>
                        <td class="num" {!! $cellr !!}><font color="#0000FF">{{ number_format($row->gm, 2, '.', '') }}</font></td>
                        @if($advisorIdx === 1)
                            <td class="num" {!! $cellr !!} rowspan="{{ max(1, $advisorCount) }}">{{ number_format($report['total_advisor'], 2, '.', '') }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr bgcolor="#CEE7FF">
                    <td {!! $cell !!}></td>
                    <td {!! $cell !!}><b>Total General</b></td>
                    <td {!! $cellr !!}><b><font color="#0000FF">0.00</font></b></td>
                    <td class="num" {!! $cellc !!} colspan="2"><b><font color="#0000FF">{{ number_format($report['total_resumen'], 2, '.', '') }}</font></b></td>
                </tr>
            </tfoot>
        </table>
    @endif
@endsection
