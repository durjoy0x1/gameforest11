package com.gameforest.core;

/** Transaction types. Only the four incoming types are eligible for automatic verification. */
public enum TxnType {
    BKASH_MERCHANT_PAYMENT(true), BKASH_CASH_IN(true), NAGAD_MONEY_RECEIVED(true), ROCKET_CASH_IN(true),
    BKASH_OUTGOING(false), NAGAD_OUTGOING(false), ROCKET_OUTGOING(false);

    public final boolean eligible;

    TxnType(boolean eligible) { this.eligible = eligible; }
}
