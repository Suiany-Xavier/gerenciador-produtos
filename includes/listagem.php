<?php
declare(strict_types=1);

function opcoesOrdenacao(): array
{
    return [
        'recentes' => ['rotulo' => 'Mais recentes', 'sql' => 'criado_em DESC, id DESC'],
        'antigos' => ['rotulo' => 'Mais antigos', 'sql' => 'criado_em ASC, id ASC'],
        'nome_asc' => ['rotulo' => 'Nome: A a Z', 'sql' => 'nome ASC, id ASC'],
        'nome_desc' => ['rotulo' => 'Nome: Z a A', 'sql' => 'nome DESC, id DESC'],
        'preco_asc' => ['rotulo' => 'Preço: menor primeiro', 'sql' => 'preco ASC, id ASC'],
        'preco_desc' => ['rotulo' => 'Preço: maior primeiro', 'sql' => 'preco DESC, id DESC'],
    ];
}

function validarOrdenacao(mixed $valor): string
{
    // Só permite trechos SQL definidos pela aplicação.
    return is_string($valor) && isset(opcoesOrdenacao()[$valor]) ? $valor : 'recentes';
}
