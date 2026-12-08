=== Facturito Datos Fiscales Argentina for WooCommerce ===
Contributors: cliftonrmaize
Donate link: https://ko-fi.com/leonicapps
Tags: arca, afip, argentina, factura, cuit
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Collect and validate Argentine invoicing data (ARCA, ex AFIP) at WooCommerce checkout and know which invoice type (A, B or C) each order needs.

== Description ==

Every sale in Argentina needs an electronic invoice authorized by ARCA (formerly AFIP), and the invoice type depends on the tax status of both the store and the customer. This plugin adds an **"I want an invoice with my details"** checkbox to the WooCommerce checkout. When the customer ticks it, the plugin asks for:

* **VAT status** (Condición frente al IVA): final consumer, registered VAT taxpayer, monotributo, exempt, and others from ARCA's table.
* **CUIT / CUIL or DNI**: the CUIT check digit is verified, and a CUIT is required when the VAT status needs one.
* **Legal name** (not asked to final consumers).

The VAT status of the customer is the value ARCA asks for in every electronic invoice (CondicionIVAReceptorId), so the data is ready for any invoicing system.

If the customer does not tick the box, the order is treated as an anonymous final consumer sale. Above the amount set by ARCA for identifying final consumers (configurable), the checkout asks for a DNI or CUIT.

Once the store sets its own VAT status, each order shows the invoice that applies (for example "Factura B · DNI 12345678") on the order screen and in an "Invoice" column of the orders list. From **WooCommerce → Facturito – Datos fiscales** the store can download a CSV with every order in a date range, the invoice type and ARCA code, the customer's tax data and the amounts, ready to be loaded into any invoicing system.

Works with the block checkout (default) and the classic checkout, and is compatible with High-Performance Order Storage (HPOS). Registered customers get their tax data pre-filled from their last purchase.

The user interface is in Spanish, because it is meant for stores in Argentina.

Facturito is an independent plugin. It is not affiliated with, endorsed by or sponsored by ARCA (Agencia de Recaudación y Control Aduanero, formerly AFIP), WooCommerce or Automattic. Those names are used only to describe what the plugin works with.

= En español =

Datos para la **factura electrónica de ARCA (ex AFIP)** en WooCommerce: agrega al checkout la casilla para pedir factura con datos y solicita la condición frente al IVA (consumidor final, responsable inscripto, monotributo, exento y las demás de la tabla de ARCA), el CUIT / CUIL o DNI con dígito verificador y la razón social. Cada pedido muestra qué comprobante corresponde (Factura A, B o C) y todo se exporta a CSV para cargarlo en tu sistema de facturación.

Facturito es un plugin independiente: no está afiliado a ARCA (ex AFIP), a WooCommerce ni a Automattic.

= Privacy =

The plugin does not send any data to external services. Tax data is stored in the order and, for registered customers, in their user profile.

== Frequently Asked Questions ==

= Does it issue the invoices with ARCA? =

Not this plugin. It collects and validates the data and tells you which invoice applies. Export the CSV to your invoicing system.

= Does it check that the CUIT is registered with ARCA? =

No. It validates the format and the check digit.

== Changelog ==

= 0.1.0 =
* First release.
