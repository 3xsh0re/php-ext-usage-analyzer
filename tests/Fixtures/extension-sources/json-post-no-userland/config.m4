PHP_ARG_ENABLE([json_post], [whether to enable json_post support])
PHP_NEW_EXTENSION(json_post, php_json_post.c, $ext_shared)
