# VAT diagnostics

Open **Stores → VAT Diagnostics** in Magento Admin and select a store view. A role needs the **View VAT Diagnostics** permission. The report uses the effective configuration for the selected view and checks the same setting when it is inherited from its website or the default scope. Use **Store settings** to open the corresponding configuration when your role has access.

To run the same report on the command line, provide an existing numeric store view ID.

```bash
bin/magento kramkit:vat:diagnose --store=1
bin/magento kramkit:vat:diagnose --store=1 --format=json
bin/magento kramkit:vat:diagnose --store=1 --probe
```

The report covers the PHP runtime, registry settings, customer and shipping tax class mappings, address monitoring, and email alert setup. The cron result reports Magento's latest recorded execution of the shared address review job. Queue totals apply to the selected store view. A mapped tax class is checked for existence and type. Use the VAT Desk to preview a route's class selection and test actual quote totals to verify its tax rates.

JSON includes the store ID and code, status totals, named sections with stable check keys, and an array of probe results. Each check has a level of `ok`, `info`, `warning`, or `error` and an action when the report has a suggested remedy. The command exits with `0` for a completed report with no error-level checks, `1` for an error-level result or an unavailable report, and `2` for invalid input. Warnings merit review and allow a successful exit. The CLI and web server can use different PHP builds or configuration files.

## Public connectivity probes

Select **Test connectivity** in Admin or add `--probe` to the CLI command to request the Commission's [VIES REST status](https://ec.europa.eu/taxation_customs/vies/rest-api/check-status) and [SOAP definition](https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl). Each request uses HTTPS with certificate checks, permits up to five seconds, and honors the store's IPv4 setting. The default report makes no external requests. The two endpoints are public and each receives a GET with no taxpayer details. Results report connection, DNS, timeout, TLS, HTTP, and response-format problems using fixed descriptions.

A successful SOAP definition probe confirms that the public definition can be downloaded and recognized from the current PHP runtime. The REST status reflects what VIES currently reports, including partial outages of national services. Both probes can help diagnose checkout issues. Use an authorized VAT check to verify a particular registration.
