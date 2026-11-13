# Zuk zeuk (S1): produktuak curl bidez — SOLUZIOA

Modeloa: `product.product`. Eremuak: `name` (izena), `default_code` (barne-erreferentzia),
`list_price` (salmenta-prezioa). Egiaztatu `/doc` orrian: http://localhost:8069/doc → `product.product`.

```bash
export ODOO_API_KEY=itsatsi-hemen-gakoa
```

## 1. Produktuak irakurri

```bash
curl -s -X POST http://localhost:8069/json/2/product.product/search_read \
  -H "Authorization: bearer $ODOO_API_KEY" \
  -H "Content-Type: application/json" \
  -H "X-Odoo-Database: antzokia" \
  -H "User-Agent: antzokia-laravel" \
  -d '{"domain": [], "fields": ["name", "default_code", "list_price"], "limit": 5}'
```

```json
[{"id": 46, "name": "Local Delivery", "default_code": "Delivery_010", "list_price": 10.0}, ...]
```

## 2. Iragazi: 100 € baino garestiagoak

```bash
curl -s -X POST http://localhost:8069/json/2/product.product/search_read \
  -H "Authorization: bearer $ODOO_API_KEY" \
  -H "Content-Type: application/json" \
  -H "X-Odoo-Database: antzokia" \
  -H "User-Agent: antzokia-laravel" \
  -d '{"domain": [["list_price", ">", 100]], "fields": ["name", "list_price"], "limit": 5}'
```

## 3. Zenbat produktu?

```bash
curl -s -X POST http://localhost:8069/json/2/product.product/search_count \
  -H "Authorization: bearer $ODOO_API_KEY" \
  -H "Content-Type: application/json" \
  -H "X-Odoo-Database: antzokia" \
  -H "User-Agent: antzokia-laravel" \
  -d '{"domain": []}'
```

## 4. Erroreak

- Eremu okerra (`"fields": ["prezioa"]`) → 500, `"Invalid field 'prezioa' on 'product.product'"`.
- Gaki okerra → 401, `"Invalid apikey"`.
