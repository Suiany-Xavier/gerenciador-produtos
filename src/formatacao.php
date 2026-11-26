<?php

declare(strict_types=1);

/** Formata um valor como moeda brasileira: "1234.5" → "R$ 1.234,50". */
function formatarPreco(string|float|int|null $valor): string
{
    // Os valores DECIMAL do PDO chegam como texto; evita perder centavos em totais altos.
    if (is_string($valor) && preg_match('/\A(-?)([0-9]+)(?:\.([0-9]{1,2}))?\z/', $valor, $partes)) {
        $inteiro = ltrim($partes[2], '0');
        $inteiro = $inteiro !== '' ? $inteiro : '0';
        $inteiro = preg_replace('/\B(?=([0-9]{3})+(?![0-9]))/', '.', $inteiro);
        return 'R$ ' . $partes[1] . $inteiro . ',' . str_pad($partes[3] ?? '', 2, '0');
    }
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

/**
 * Converte o preço digitado ("12,50", "1.234,56" ou "12.50") para o formato do banco ("1234.56").
 * Retorna null quando o valor é inválido ou fora de 0 a 99.999.999,99.
 */
function normalizarPreco(string $valor): ?string
{
    $valor = trim($valor);
    // Separador de milhares só é aceito junto à vírgula decimal: 1.234,56.
    if (preg_match('/\A[0-9]{1,3}(?:\.[0-9]{3})+,[0-9]{1,2}\z/', $valor)) {
        $valor = str_replace('.', '', $valor);
    }
    $valor = str_replace(',', '.', $valor);
    if (!preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/', $valor, $partes)) {
        return null;
    }
    $inteiro = ltrim($partes[1], '0');
    return ($inteiro !== '' ? $inteiro : '0') . '.' . str_pad($partes[2] ?? '', 2, '0');
}

/** Exibe um preço do banco no formato do formulário: "1234.50" → "1234,50". */
function precoParaFormulario(string $valor): string
{
    return str_replace('.', ',', $valor);
}
