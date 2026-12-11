=== AutoBlog ===
Contributors: paulommaeda
Tags: rss, autoblog, feed import, ai, translation
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 5.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Importa posts de feeds RSS/Atom ou de qualquer blog (sem RSS) com reescrita e tradução por IA (OpenAI ChatGPT, Anthropic Claude e Google Gemini).

== Description ==

Continuação do AutoBlog 4.x da WPMU DEV, reescrito para WordPress e PHP atuais. Veja o README.md para a documentação completa.

== Changelog ==

= 5.4.0 =
* Opção para publicar no Facebook e no Instagram todo post publicado no site (importado ou escrito à mão, na hora ou agendado).

= 5.3.0 =
* Posts para Facebook e Instagram: resumo com hashtags (IA), imagem destacada adaptada a cada rede e publicação automática pela API da Meta, na mesma fila de um post por vez.

= 5.2.0 =
* Importa um post por vez: as importações nunca rodam em paralelo e a próxima só começa quando a anterior termina, com pausa configurável. Evita sobrecarregar o servidor.

= 5.1.0 =
* Importa de blogs sem RSS: basta colar a URL do site. O plugin encontra o feed escondido, usa a API REST quando o site é WordPress ou lê os links dos artigos da página.

= 5.0.0 =
* Reescrita completa, com IA (OpenAI, Claude, Gemini), artigo completo, imagens, atualizações via GitHub e interface em português.
