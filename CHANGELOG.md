# Changelog

## 5.4.0

- **Todo post publicado no site vai para o Facebook e o Instagram** (opção em Configurações → Facebook e Instagram → Publicação automática): posts importados ou escritos à mão, publicados na hora ou agendados. O resumo e as imagens são criados na fila, em segundo plano, então publicar no site continua rápido.
- Escolha dos tipos de post (padrão: Posts).
- Caixa no editor para deixar um post de fora: "Não publicar este post nas redes".
- Posts que já estavam publicados não são enviados, e editar um post publicado não publica de novo.

## 5.3.0

- **Facebook e Instagram.** Para cada post importado, o AutoBlog cria:
  - um **resumo curto** para cada rede, escrito pela IA no idioma do post (ou feito a partir do resumo do post quando não há chave de IA), com **hashtags**;
  - a **imagem destacada adaptada** a cada rede: Facebook 1200×630 (ou quadrada/vertical) e Instagram 1080×1350 (ou quadrada), recortada para preencher o formato, com o título e o nome do site escritos por cima (opcional). Posts sem imagem ganham um cartão colorido com o título.
- **Publicação automática** na Página do Facebook (foto + texto com link, ou prévia de link) e no Instagram profissional vinculado, pela Graph API da Meta. Usa a mesma fila de um post por vez: importa um post, publica nas redes, importa o próximo…
- Posts importados como rascunho ou agendados vão para as redes quando são publicados no site.
- Caixa **Facebook e Instagram** no editor de cada post (também para posts escritos à mão): ver e editar os textos, baixar as imagens, copiar o texto, gerar de novo e publicar agora.
- Botão **Conectar** nas Configurações: encontra suas Páginas e a conta do Instagram de cada uma a partir de um token e guarda o token da Página (que não expira).
- Falhas na publicação são tentadas de novo depois de 15 min, 1 h e 6 h.
- Fonte DejaVu Sans Bold incluída (licença livre, em `assets/fonts`).

## 5.2.0

- **Um post por vez, sem sobrecarregar o servidor.** Nunca há duas importações rodando ao mesmo tempo no site, venham elas do WP-Cron, da URL de cron, do botão "Executar agora" ou do WP-CLI (trava global no banco de dados, à prova de execuções simultâneas).
- Cada execução importa 1 post (somando todos os feeds) e a próxima só é agendada **depois que a anterior termina**, com uma **pausa entre posts** configurável (padrão de 60 segundos).
- "Posts por execução" agora vale para todos os feeds juntos, com padrão 1. Instalações que estavam no padrão antigo (5) passam para 1 automaticamente.
- Um post que falha (erro da IA, da página ou ao salvar) não trava a fila: ele espera para tentar de novo (15 min, 1 h, 6 h e depois 1 dia) enquanto os outros seguem.
- "Executar agora" importa 1 post e deixa o resto na fila em segundo plano.
- WP-CLI: `wp autoblog run --limit=N` (0 = sem limite).

## 5.1.0

- **Importar de qualquer blog, mesmo sem RSS**: cole a URL do site (página inicial, lista de posts ou categoria) e o AutoBlog descobre sozinho como ler os posts:
  1. a própria URL é um feed;
  2. feed da seção colada (por exemplo, o feed de uma categoria);
  3. **API REST do WordPress**, quando o site é WordPress (conteúdo completo, imagem destacada, autor, categorias e tags);
  4. feed anunciado na página ou em endereços comuns (`/feed/`, `/rss.xml`, `/atom.xml`...);
  5. **leitura da página**: encontra os links dos artigos (ignorando menu, rodapé, barra lateral e paginação) e extrai de cada artigo o título, o texto, a data, o autor, a imagem e as tags.
- Campo "Como ler os posts" no feed (detectar automaticamente, RSS, WordPress ou página) e botão **Encontrar posts**, que mostra o que foi encontrado e os primeiros títulos.
- O nome do feed é preenchido com o nome do site quando fica vazio.
- Se a fonte parar de funcionar, ela é detectada de novo automaticamente.
- Posts já importados são ignorados antes de qualquer download, e artigos recusados pelos filtros não são baixados de novo por uma semana.
- Novos filtros para desenvolvedores: `autoblog_article_links`, `autoblog_article_link_min_score`, `autoblog_user_agent`.

## 5.0.0

Reescrita completa do AutoBlog 4.1.1 (WPMU DEV), descontinuado.

- IA para reescrever e/ou traduzir os posts importados: OpenAI (ChatGPT), Anthropic (Claude) e Google Gemini.
- Novo título, resumo (meta descrição) e tags gerados pela IA, com instruções extras por feed.
- Teste da IA em um item do feed antes de publicar (prévia lado a lado, nada é salvo).
- Busca do artigo completo na página original quando o feed só traz um resumo.
- Imagem destacada automática (media:content, enclosure, og:image ou primeira imagem) e download das imagens do texto para a biblioteca de mídia.
- URL canônica apontando para o original (compatível com Yoast SEO e Rank Math).
- Atualizações pelo painel do WordPress a partir das releases do GitHub, com suporte a atualização automática.
- Agendamento por WP-Cron, URL secreta para cron real e comandos WP-CLI (`wp autoblog list`, `wp autoblog run`).
- Registro de processamento com filtros e estatísticas dos últimos 7 dias.
- Interface em português do Brasil.
- Compatível com os feeds, posts e registros criados pelo AutoBlog 4.x (mesmas tabelas e metadados).
- Requer WordPress 6.0+ e PHP 7.4+.
- Removidos: complementos de Twitter/YouTube e o painel/notificações da WPMU DEV.
