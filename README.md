# AutoBlog 5

Plugin WordPress que importa posts automaticamente de feeds RSS/Atom **ou de qualquer blog, mesmo sem RSS** e, se você quiser, **reescreve e/ou traduz** cada artigo com IA: **OpenAI (ChatGPT)**, **Anthropic (Claude)** ou **Google Gemini**.

É a continuação do antigo AutoBlog 4.x da WPMU DEV (descontinuado, GPL), reescrito do zero para WordPress e PHP atuais. Os feeds criados na versão antiga continuam funcionando.

## Recursos

- **Feeds RSS/Atom** com agendamento (de 15 min a 1 dia), período ativo e limite de itens.
- **Blogs sem RSS**: cole a URL do site e o AutoBlog descobre como ler os posts (veja [Importar de um blog sem RSS](#importar-de-um-blog-sem-rss)).
- **IA por feed**: reescrever no mesmo idioma, traduzir fielmente ou reescrever + traduzir para qualquer idioma.
  - Gera novo título, resumo/meta descrição e tags.
  - Campo de instruções extras (tom, público, tamanho dos parágrafos etc.).
  - Escolha do provedor e do modelo por feed; o que fazer se a IA falhar (pular e tentar de novo, importar como rascunho ou importar o original).
  - **Prévia**: teste a IA num item do feed e compare original × versão da IA antes de ativar.
- **Artigo completo**: busca o texto inteiro na página original quando o feed só tem um resumo.
- **Imagens**: imagem destacada automática (media:content, enclosure, og:image ou primeira imagem) e download das imagens do texto para a biblioteca de mídia.
- **Filtros**: todas/qualquer/nenhuma das palavras, frase exata, categorias do feed e expressão regular.
- **Publicação**: tipo de post, status, autor, categoria, tags, categorias do feed como tags/categorias, data original ou da importação, link para a fonte, URL canônica (compatível com Yoast e Rank Math).
- **Duplicados** detectados por GUID e link; opção de atualizar posts quando o original muda.
- **Registro** de processamento e estatísticas.
- **Facebook e Instagram**: resumo com hashtags e imagem destacada adaptada a cada rede, com publicação automática (veja [Facebook e Instagram](#facebook-e-instagram)).
- **Um post por vez**: as importações nunca rodam em paralelo; cada execução importa 1 post e a próxima só começa quando a anterior termina, com pausa configurável (padrão de 60 s). Ideal para hospedagem compartilhada.
- **Cron**: WP-Cron, URL secreta para cron real do servidor ou WP-CLI.
- **Atualizações pelo painel do WordPress** direto das releases deste repositório.
- Interface em português do Brasil.

## Instalação

1. Baixe o `autoblog.zip` da [última release](https://github.com/paulommaeda/autoblog/releases/latest).
2. No WordPress: **Plugins → Adicionar novo → Enviar plugin**, escolha o zip e ative.
3. Se o AutoBlog 4.x antigo estiver instalado, **desative-o** (o novo usa os mesmos feeds; com os dois ativos os posts seriam importados em dobro).
4. Vá em **AutoBlog → Configurações**, cole a chave de API do provedor que quiser usar e clique em **Testar chave e listar modelos**.
5. Em **AutoBlog → Adicionar feed**, cole a URL do feed ou do blog, clique em **Encontrar posts**, escolha o modo de IA e salve. Use **Prévia / testar IA** para ver o resultado antes.

### Chaves de API

| Provedor | Onde obter | Modelo padrão |
|---|---|---|
| OpenAI (ChatGPT) | https://platform.openai.com/api-keys | `gpt-5.4-mini` |
| Anthropic (Claude) | https://console.anthropic.com/settings/keys | `claude-opus-5-5` |
| Google Gemini | https://aistudio.google.com/apikey | `gemini-3.5-flash` |

Os modelos mudam com frequência: use o botão **Testar chave e listar modelos** para ver os disponíveis para a sua conta e escolher outro (por exemplo `claude-sonnet-5-5` ou `claude-haiku-5-5`, mais baratos que o Opus). Cada feed pode usar um provedor/modelo diferente.

Para não guardar as chaves no banco, defina-as no `wp-config.php` (elas têm prioridade):

```php
define( 'AUTOBLOG_OPENAI_API_KEY', 'sk-...' );
define( 'AUTOBLOG_ANTHROPIC_API_KEY', 'sk-ant-...' );
define( 'AUTOBLOG_GEMINI_API_KEY', '...' );
```

### Custos

Cada post processado é uma chamada paga à API do provedor. Para controlar gastos, ajuste **Posts por execução** e **Tamanho máximo do artigo** nas Configurações e o intervalo de verificação de cada feed.

## Importar de um blog sem RSS

No campo **URL do feed ou do site** você pode colar simplesmente o endereço do blog: a página inicial, a lista de posts (`/blog/`) ou uma categoria. Com **Como ler os posts** em *Detectar automaticamente*, o AutoBlog tenta, nesta ordem:

1. **A URL já é um feed** RSS/Atom.
2. **Feed da seção colada**: se você colou uma categoria e ela tem feed próprio, ele é usado (assim só vêm os posts daquela categoria).
3. **API REST do WordPress** (página inicial de sites WordPress): traz o conteúdo completo, a imagem destacada, o autor, as categorias e as tags.
4. **Feed escondido**: o anunciado no código da página ou em endereços comuns (`/feed/`, `/rss.xml`, `/atom.xml`, `/index.xml`...).
5. **Leitura da página**: o plugin encontra os links dos artigos (ignora menu, cabeçalho, rodapé, barra lateral, paginação e páginas de categoria/tag/autor) e, para cada artigo novo, baixa a página e extrai título, texto, data, autor, imagem e tags (meta tags `og:`/`article:` e JSON-LD).

Clique em **Encontrar posts** para ver o que foi detectado e os primeiros títulos antes de salvar. Se o site mudar e a fonte parar de funcionar, a detecção roda de novo sozinha.

Dicas:
- Se a leitura da página pegar links errados (ou nenhum), cole a URL da **lista de posts** do blog, não da página inicial institucional.
- Sites montados só com JavaScript (a página chega vazia sem o navegador executar scripts) e sites que bloqueiam robôs não funcionam na leitura da página.
- Respeite os direitos autorais: prefira reescrever com IA, manter o link para a fonte e a URL canônica, ou importar apenas de sites que permitem a reprodução.

## Facebook e Instagram

Ative em cada feed, na seção **Redes sociais**. A cada post importado, o AutoBlog:

1. escreve um **resumo para o Facebook** (2 a 3 frases + link) e uma **legenda para o Instagram** (primeira linha forte, frases curtas e a chamada "Matéria completa no link da bio"), com **hashtags**. Usa o provedor de IA do feed ou o padrão; sem chave de IA, monta o texto a partir do resumo do post;
2. **adapta a imagem destacada**: recorta e redimensiona para o Facebook (1200×630) e para o Instagram (1080×1350), e, se você quiser, escreve o título e o nome do site por cima, com um degradê escuro para dar leitura. Posts sem imagem ganham um cartão colorido com o título;
3. **publica** na Página do Facebook e no Instagram, se a publicação automática estiver marcada no feed.

Tudo aparece na caixa **Facebook e Instagram** do editor do post, onde dá para editar os textos, baixar as imagens, gerar de novo ou publicar na hora. A caixa também funciona em posts escritos à mão.

Para mandar **todo post publicado no site** (importado ou escrito à mão, na hora ou agendado), marque em **Configurações → Facebook e Instagram → Publicação automática** as redes e os tipos de post. Para deixar um post específico de fora, marque **Não publicar este post nas redes** no editor dele. Posts que já estavam publicados antes não são enviados, e editar um post publicado não publica de novo.

A publicação entra na mesma fila de **um post por vez** das importações. Posts em rascunho ou agendados só vão para as redes quando forem publicados no site.

### Conectar a Página do Facebook e o Instagram

Requisitos: uma **Página do Facebook** e uma conta **profissional do Instagram** (Empresa ou Criador de conteúdo) **vinculada a essa Página**. Seu site precisa estar no ar com HTTPS, porque o Instagram baixa a imagem direto do site.

1. Em [developers.facebook.com](https://developers.facebook.com/apps), crie um app (tipo **Empresa**). Ele pode ficar em modo de desenvolvimento enquanto só você, que é administrador da Página, usa.
2. Abra o **Graph API Explorer** (menu Ferramentas), escolha o seu app e em **Permissões** adicione: `pages_show_list`, `pages_manage_posts`, `pages_read_engagement`, `instagram_basic`, `instagram_content_publish` (e `business_management`, se a Página estiver num Gerenciador de Negócios). Clique em **Generate Access Token** e autorize a Página e o Instagram.
3. Copie o token, abra o **Depurador de token de acesso** (Ferramentas → Access Token Debugger), cole e clique em **Estender token de acesso**. Copie o token longo gerado.
4. No WordPress, em **AutoBlog → Configurações → Facebook e Instagram**, cole o token e clique em **Conectar / encontrar Páginas**. Escolha a Página e clique em **Salvar configurações**. O plugin guarda o token da Página, que não expira, e o ID da conta do Instagram.
5. No feed, marque **Publicar automaticamente no Facebook/Instagram**.

Se a senha do Facebook mudar ou o acesso for removido, o token deixa de funcionar. O AutoBlog avisa na caixa do post, e é só repetir os passos 2 a 4. Para não guardar o token no banco de dados, defina `define( 'AUTOBLOG_META_TOKEN', '...' );` no `wp-config.php`.

## Cron

O WP-Cron só roda quando o site recebe visitas. Para importações no horário certo, crie um cron job no servidor com a URL secreta mostrada em **Configurações**:

```bash
*/5 * * * * curl -s "https://seusite.com.br/?autoblog_cron=CHAVE" > /dev/null
```

Ou use o WP-CLI:

```bash
wp autoblog list
wp autoblog run              # processa os feeds pendentes
wp autoblog run --feed=3     # processa um feed agora
wp autoblog run --all        # processa todos agora
wp autoblog run --limit=10   # importa até 10 posts nesta execução (0 = sem limite)
```

### Um post por vez

Para não sobrecarregar o servidor, o AutoBlog importa **um post por execução** e nunca roda duas importações ao mesmo tempo, mesmo que o WP-Cron, a URL de cron e o botão "Executar agora" sejam disparados juntos. Quando um feed tem vários posts novos, o próximo é agendado só depois que o anterior termina, respeitando a **Pausa entre posts** (padrão de 60 segundos). Os dois valores ficam em **Configurações → Processamento**.

Se você usa só o cron do servidor (com `DISABLE_WP_CRON`), cada chamada da URL importa um post. Com o cron a cada 5 minutos, isso dá até 12 posts por hora.

Se um post falha (erro da IA, da página de origem ou ao salvar), ele espera para tentar de novo (15 min, 1 h, 6 h e depois 1 dia) e os outros seguem na fila.

## Atualizações

O plugin consulta as releases deste repositório. Quando uma nova versão é publicada ela aparece em **Painel → Atualizações** como qualquer plugin, e a atualização automática pode ser ativada na tela de Plugins. Há também o link **Verificar atualizações** na lista de plugins.

### Publicar uma nova versão (para o mantenedor)

1. Altere a versão em `autoblog.php` (cabeçalho `Version:` e a constante `AUTOBLOG_VERSION`).
2. Adicione a seção da versão no `CHANGELOG.md` (`## 5.0.1`).
3. Faça commit e envie para o `main`.
4. Publique a release: no GitHub, **Releases → Draft a new release**, crie a tag `v5.0.1` e clique em **Publish release** (ou, no seu computador, `git tag v5.0.1 && git push origin v5.0.1`).

O GitHub Actions (`.github/workflows/release.yml`) valida a versão, gera o `autoblog.zip` e anexa à release. Os sites recebem a atualização em até 6 horas (ou na hora, com **Verificar atualizações**).

## Para desenvolvedores

Ganchos mantidos da versão 4.x: `autoblog_pre_post_insert`, `autoblog_pre_post_update`, `autoblog_post_post_insert`, `autoblog_post_post_update`, `autoblog_post_content_before_import`, `autoblog_feed_details`, `autoblog_update_duplicates`, `autoblog_terms_assigned`, `autoblog_source_link`.

Redes sociais: `autoblog_social_caption` (texto final de cada rede), `autoblog_social_system_prompt`, `autoblog_social_font` (outra fonte TTF para a imagem), `autoblog_instagram_poll_seconds`, ação `autoblog_social_published`.

Fontes: `autoblog_article_links` (ajustar a lista de links de artigos lidos de uma página), `autoblog_article_link_min_score` (rigor da detecção de links, padrão 4), `autoblog_user_agent`.

Novos: `autoblog_ai_providers` (registrar outro provedor), `autoblog_ai_system_prompt`, `autoblog_ai_result`, `autoblog_openai_request`, `autoblog_anthropic_request`, `autoblog_gemini_request`, `autoblog_run_time_budget`.

Traduções: edite `tools/pt_BR.json` e rode `python3 tools/i18n.py` para gerar `languages/*.po/.mo/.pot`.

Desinstalar o plugin remove as configurações, mas mantém feeds e registros (compartilhados com a versão 4.x). Para apagar tudo, defina `define( 'AUTOBLOG_UNINSTALL_DELETE_DATA', true );` antes de excluir.

## Licença

GPL-2.0-or-later. Baseado no AutoBlog 4.1.1 © Incsub / WPMU DEV.

A fonte DejaVu Sans Bold (`assets/fonts/`) é distribuída sob a licença livre Bitstream Vera/DejaVu, incluída em `assets/fonts/LICENSE-DejaVu.txt`.
