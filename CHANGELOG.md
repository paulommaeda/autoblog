# Changelog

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
