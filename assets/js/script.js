/* Santo do Dia — Grupo Perussi
   Ao trocar a data no seletor, envia o formulário automaticamente.
   O restante da história abre em dropdown, como nas Festas
   Litúrgicas: o texto já vem na página, o botão só abre e fecha. */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.santo-do-dia-gp .santo-gp-date-input').forEach(function (input) {
    input.addEventListener('change', function () {
      if (input.value) {
        var form = input.closest('form');
        if (form) form.submit();
      }
    });
  });

  document.querySelectorAll('.santo-do-dia-gp .santo-gp-expandir').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var card = btn.closest('.santo-gp-card');
      if (!card) return;
      var detalhe = card.querySelector('.santo-gp-detalhe');
      if (!detalhe) return;

      var aberto = !detalhe.hidden;
      detalhe.hidden = aberto;
      btn.setAttribute('aria-expanded', aberto ? 'false' : 'true');
      btn.innerHTML = aberto ? 'Ver texto completo \u25BC' : 'Fechar texto \u25B2';
    });
  });
});
