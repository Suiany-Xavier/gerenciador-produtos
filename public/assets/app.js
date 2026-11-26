// Comportamentos da interface. Fica em arquivo separado (sem JS inline) para
// que a Content-Security-Policy possa bloquear scripts injetados.
document.addEventListener('click', (evento) => {
    const botao = evento.target.closest('[data-fechar-aviso]');
    if (botao) {
        botao.parentElement.remove();
    }
});

document.addEventListener('submit', (evento) => {
    const mensagem = evento.target.dataset.confirmar;
    if (mensagem && !window.confirm(mensagem)) {
        evento.preventDefault();
    }
});

// Alterar ordenação, "itens por página" ou "só para repor" atualiza a lista na hora.
document.addEventListener('change', (evento) => {
    if (evento.target.matches('[data-enviar-ao-mudar]')) {
        evento.target.form.requestSubmit();
    }
});
