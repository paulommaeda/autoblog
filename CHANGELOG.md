# Changelog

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
