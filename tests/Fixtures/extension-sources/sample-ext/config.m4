PHP_ARG_ENABLE(sampleext, whether to enable sampleext support,
[  --enable-sampleext           Enable sampleext support])

PHP_NEW_EXTENSION(sampleext, sampleext.c, $ext_shared)