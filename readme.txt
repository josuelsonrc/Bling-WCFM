=== Bling ERP for WooCommerce + WCFM Marketplace ===
Contributors: codex
Requires at least: 6.4
Requires PHP: 8.2
Tested up to: 6.6
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: Proprietary

Integracao entre Bling ERP, WooCommerce e WCFM Marketplace com OAuth 2.0 por vendedor, filas, logs, webhooks e REST API propria.

== Recursos ==

* OAuth 2.0 Authorization Code por vendedor.
* Tokens criptografados em user meta.
* Renovacao automatica de token e suporte ao header enable-jwt: 1.
* Exportacao de pedidos WooCommerce separados por vendedor WCFM.
* Importacao/exportacao de produtos por SKU e ID Bling.
* Sincronizacao de estoque manual, automatica e via fila.
* Sincronizacao de clientes como contatos Bling.
* Dashboard administrativo em WooCommerce > Bling ERP.
* Dashboard do vendedor no WCFM em Minha Integracao Bling.
* Logs em tabela propria com exportacao CSV e Excel.
* REST API propria para produtos, pedidos, estoque, clientes, logs, jobs e webhooks.
* Estrutura inicial para status de NF-e/NFC-e/NFS-e nos pedidos.
* Compatibilidade declarada com HPOS.

== Configuracao ==

1. Ative WooCommerce e WCFM Marketplace.
2. Ative este plugin.
3. Acesse WooCommerce > Bling ERP.
4. Informe Client ID e Client Secret do aplicativo Bling.
5. Cadastre no Bling a URL de callback exibida na tela do plugin.
6. Configure os escopos do aplicativo Bling para produtos, pedidos de venda, contatos, estoque e dados basicos da empresa.
7. Cada vendedor deve abrir Minha Integracao Bling no WCFM e clicar em Conectar conta Bling.

== Endpoints REST ==

Namespace: /wp-json/bling-wcfm/v1

* GET /oauth/callback
* POST /oauth/connect
* POST /oauth/revoke
* GET /status
* GET /logs
* POST /products/import
* POST /products/export
* POST /orders/export
* POST /stock/sync
* POST /customers/sync
* GET /sync/jobs
* POST /webhooks/bling

== Webhooks ==

URL base:

/wp-json/bling-wcfm/v1/webhooks/bling?vendor_id=ID_DO_VENDEDOR&secret=SEGREDO

Se um segredo for configurado no admin, envie-o por query string secret ou pelo header x-bling-wcfm-secret.

== Filtros para customizacao ==

* bling_wcfm_api_endpoint
* bling_wcfm_order_payload
* bling_wcfm_contact_payload
* bling_wcfm_import_product_data
* bling_wcfm_export_product_payload
* bling_wcfm_stock_payload

== Observacoes comerciais ==

Os formatos de payload do Bling podem variar conforme escopos, modulo contratado e evolucao da API. Os filtros acima existem para ajustar campos especificos sem alterar o nucleo do plugin.
