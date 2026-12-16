=== Santo do Dia – Vatican News ===
Contributors: Grupo Perussi
Tags: santo do dia, santos, católico, vatican news, calendário litúrgico
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Exibe o Santo do Dia com nome, história e imagem, direto do Vatican News em português.

== Description ==

O plugin busca o Santo do Dia no Vatican News (https://www.vaticannews.va/pt/santo-do-dia.html) e exibe na sua página:

* Nome do santo em destaque
* Imagem grande do santo (quando houver)
* Introdução da história no cartão e o restante em dropdown, ao clicar em "Ver texto completo" — o link "Ver no Vatican News" fica só no final do texto completo
* Os outros santos do mesmo dia, quando houver, no mesmo modelo de cartão com dropdown

A data padrão é sempre **hoje em Brasília (UTC-3)**, independente do fuso horário do servidor. O visitante pode escolher outra data no seletor, voltar ao dia anterior ou avançar para o próximo dia. O calendário dos santos é anual e se repete, então a data vale pelo mês e dia.

Fonte principal: o feed RSS oficial do Vatican News (https://www.vaticannews.va/pt/santo-do-dia.rss.xml), que traz o ano todo, com imagem em alta resolução e a biografia. Para não buscar esse feed grande a cada visita, o resultado de cada dia fica em cache por 24 horas (ajustável em Configurações > Santo do Dia).

Desenvolvido por **Grupo Perussi — https://grupoperussi.cloud**

== Installation ==

1. No painel do WordPress, vá em Plugins > Adicionar novo > Enviar plugin.
2. Envie o arquivo ZIP e ative o plugin.
3. Crie ou edite uma página e cole o shortcode `[santo_do_dia]`.
4. Opcional: ajuste as seções em Configurações > Santo do Dia.

== Frequently Asked Questions ==

= Como exibo em uma página? =
Cole `[santo_do_dia]` no conteúdo da página.

= Como fixo uma data? =
`[santo_do_dia data="2026-12-10"]`. Sem o atributo, sempre abre no dia atual de Brasília.

= Como escondo a imagem ou os outros santos? =
`[santo_do_dia mostrar_imagem="nao" mostrar_outros="nao"]`

= De onde vêm o nome, a história e a imagem? =
Do Vatican News em português, via feed RSS oficial e, como fallback, pela página do dia.

= E se o santo não tiver imagem ou biografia longa? =
Alguns santos secundários não têm imagem nem texto longo no site original. Nesse caso o plugin mostra o nome e o texto curto disponível, sem quebrar a página.

== Changelog ==

= 1.0.2 =
* Exibição no modelo das Festas Litúrgicas: cartão com imagem grande, nome e introdução; o restante da história abre em dropdown ao clicar em "Ver texto completo", com o link "Ver no Vatican News" só no final do texto completo. Os outros santos do dia seguem o mesmo modelo.

= 1.0.1 =
* Correção do destaque: o plugin usava o 1º item do RSS como santo principal, mas a ordem do RSS não é a da página. Agora o destaque segue a ordem da página da lista do Vatican News (o 1º da lista é o principal, com imagem e biografia completa). Ex.: em 10/12 o destaque passa a ser Nossa Senhora de Loreto, e não S. Mauro.
* Cache renovado para aplicar a correção.

= 1.0.0 =
* Primeira versão: shortcode, widget, seletor de datas (Brasília UTC-3), nome + história + imagem, outros santos do dia, cache e página de configurações.
