static const zend_function_entry sampleext_functions[] = {
    PHP_FE(sampleext_runtime_only, NULL)
    PHP_ME(SampleExtClient, connect, NULL, ZEND_ACC_PUBLIC)
    PHP_ME(SampleExtClient, reset, NULL, ZEND_ACC_PUBLIC)
    ZEND_ME_MAPPING(SampleExt\\Internal\\Inspector, probe, zim_probe, NULL, ZEND_ACC_PUBLIC)
    PHP_FE_END
};

INIT_CLASS_ENTRY(ce, "SampleNativeOnly", sampleext_functions);