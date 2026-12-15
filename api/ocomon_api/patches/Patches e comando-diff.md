Rodar de dentro da pasta `ocomon_api`:
```bash
diff -u --label a/src/Connect.php --label b/src/Connect.php patches/Connect.php.original vendor/coffeecode/datalayer/src/Connect.php > patches/datalayer-connect-config.patch
```

```bash
diff -u --label a/src/CrudTrait.php --label b/src/CrudTrait.php patches/CrudTrait.php.original vendor/coffeecode/datalayer/src/CrudTrait.php > patches/datalayer-crudtrait.patch
```

```bash
diff -u --label a/src/DataLayer.php --label b/src/DataLayer.php patches/DataLayer.php.original vendor/coffeecode/datalayer/src/DataLayer.php > patches/datalayer-dataLayer.patch
```


Atualizar no `composer.json`:
```json
"extra": {
        "patches": {
            "coffeecode/datalayer": {
                "Injeção de configuração dinâmica do DBConfig": "patches/datalayer-connect-config.patch",
                "Correção no método update": "patches/datalayer-crudtrait.patch",
                "Correção no método save": "patches/datalayer-dataLayer"
            }
        },
        "enable-patching": true
    },
```

## Sobre o `cweagans/composer-patches`
https://docs.cweagans.net/composer-patches/
https://docs.cweagans.net/composer-patches/usage/recommended-workflows/

### Add a patch to your project
- Define a patch in your composer.json or your external patches file (either will work by default, but choose the appropriate place based on how your project is configured).
- Run composer patches-relock to regenerate patches.lock.json with your new patch.
- Run composer patches-repatch to delete patched dependencies and reinstall them with any defined patches 

