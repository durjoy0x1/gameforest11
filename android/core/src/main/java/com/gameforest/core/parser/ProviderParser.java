package com.gameforest.core.parser;

import com.gameforest.core.ParsedSms;

/** One provider's SMS formats. Input text is already normalised (URLs removed, single spaces). */
interface ProviderParser {
    ParsedSms parse(String normalizedText, ParsedSms result);
}
