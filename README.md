# Bling ERP for WooCommerce + WCFM Marketplace

Plugin WordPress/WooCommerce para integrar cada vendedor WCFM a sua propria conta Bling ERP.

## O que esta implementado

- OAuth 2.0 por vendedor, com `Authorization Code`, `Basic` no token endpoint, `Bearer` nas chamadas REST e `enable-jwt: 1`.
- Tokens criptografados com chaves/salts do WordPress.
- Cliente REST para API v3 do Bling com retry apos 401, rate limit por vendedor e logs.
- Exportacao de pedidos WooCommerce separados por vendedor.
- Importacao/exportacao de produtos usando SKU e ID Bling para reduzir duplicidade.
- Sincronizacao de estoque manual, por cron e por fila.
- Sincronizacao de cliente como contato Bling.
- Dashboard admin em `WooCommerce > Bling ERP`.
- Endpoint WCFM `Minha Integracao Bling` para conexao, revogacao, sync manual e logs do vendedor.
- REST API propria para produtos, pedidos, estoque, clientes, logs, jobs e webhooks.
- Tabelas proprias para logs, jobs e uso da API.
- Exportacao de logs em CSV e Excel.
- Estrutura inicial de status fiscal nos pedidos para NF-e, NFC-e e NFS-e.
- Compatibilidade HPOS declarada.

## Configuracao rapida

1. Ative o plugin.
2. Abra `WooCommerce > Bling ERP`.
3. Informe `Client ID` e `Client Secret`.
4. No aplicativo Bling, use a callback URL exibida pelo plugin.
5. Inclua escopos de produtos, pedidos de venda, contatos, estoque e dados basicos da empresa.
6. Cada vendedor acessa o WCFM e usa `Minha Integracao Bling > Conectar conta Bling`.

## Endpoints

Todos usam o namespace `/wp-json/bling-wcfm/v1`.

- `GET /oauth/callback`
- `POST /oauth/connect`
- `POST /oauth/revoke`
- `GET /status`
- `GET /logs`
- `POST /products/import`
- `POST /products/export`
- `POST /orders/export`
- `POST /stock/sync`
- `POST /customers/sync`
- `GET /sync/jobs`
- `POST /webhooks/bling`

## Customizacao

Filtros principais:

- `bling_wcfm_api_endpoint`
- `bling_wcfm_order_payload`
- `bling_wcfm_contact_payload`
- `bling_wcfm_import_product_data`
- `bling_wcfm_export_product_payload`
- `bling_wcfm_stock_payload`

Use esses filtros para adaptar payloads finais a particularidades de conta, loja, escopos e contratos do Bling.

