<?php

namespace App\Services\Payments;

class PaymentStatusMessageTranslator
{
    public static function translate(?string $statusDetail, ?string $status = null): string
    {
        return match (strtolower((string) $statusDetail)) {
            'cc_rejected_insufficient_amount' => 'Saldo ou limite insuficiente no cartão. Tente outro cartão ou conclua o presente via Pix.',
            'cc_rejected_bad_filled_security_code' => 'Código de segurança (CVV) inválido. Confira os dados do cartão e tente novamente.',
            'cc_rejected_bad_filled_date' => 'Data de validade do cartão inválida. Verifique o mês e ano de vencimento.',
            'cc_rejected_bad_filled_card_number' => 'Número do cartão inválido. Confira os dígitos informados.',
            'cc_rejected_bad_filled_other' => 'Alguns dados do cartão estão incorretos. Revise as informações e tente novamente.',
            'cc_rejected_call_for_authorize' => 'A operadora solicitou autorização do titular. Entre em contato com o banco ou pague via Pix.',
            'cc_rejected_card_disabled' => 'Este cartão ainda não está habilitado para compras online. Entre em contato com seu banco ou use outro cartão.',
            'cc_rejected_duplicated_payment' => 'Identificamos uma tentativa duplicada recente. Aguarde alguns instantes antes de tentar novamente.',
            'cc_rejected_high_risk' => 'O pagamento não foi autorizado pela análise de segurança. Tente outro cartão ou finalize com Pix.',
            'cc_rejected_max_attempts' => 'Limite de tentativas atingido para este cartão. Utilize outro cartão ou finalize com Pix.',
            'cc_rejected_other_reason' => 'Não foi possível aprovar a cobrança neste cartão. Tente outro cartão ou finalize via Pix.',
            'pending_contingency' => 'Seu pagamento está sendo processado pela operadora. Assim que for aprovado, os noivos receberão o presente.',
            'pending_review_manual' => 'Pagamento em análise de segurança pela operadora. Avisaremos assim que houver confirmação.',
            default => strtolower((string) $status) === 'in_process'
                ? 'Seu pagamento está em análise pela operadora e será confirmado automaticamente assim que aprovado.'
                : 'Não foi possível concluir o pagamento no cartão. Você pode tentar novamente ou finalizar com Pix.',
        };
    }

    public static function translateForVendorVerification(?string $statusDetail, ?string $status = null): string
    {
        return match (strtolower((string) $statusDetail)) {
            'cc_rejected_insufficient_amount' => 'Saldo ou limite insuficiente no cartão. Tente outro cartão ou conclua a assinatura via Pix.',
            'cc_rejected_bad_filled_security_code' => 'Código de segurança (CVV) inválido. Confira os dados do cartão e tente novamente.',
            'cc_rejected_bad_filled_date' => 'Data de validade do cartão inválida. Verifique o mês e ano de vencimento.',
            'cc_rejected_bad_filled_card_number' => 'Número do cartão inválido. Confira os dígitos informados.',
            'cc_rejected_bad_filled_other' => 'Alguns dados do cartão estão incorretos. Revise as informações e tente novamente.',
            'cc_rejected_call_for_authorize' => 'A operadora solicitou autorização do titular. Entre em contato com o banco ou pague via Pix.',
            'cc_rejected_card_disabled' => 'Este cartão ainda não está habilitado para compras online. Entre em contato com seu banco ou use outro cartão.',
            'cc_rejected_duplicated_payment' => 'Identificamos uma tentativa duplicada recente. Aguarde alguns instantes antes de tentar novamente.',
            'cc_rejected_high_risk' => 'O pagamento não foi autorizado pela análise de segurança. Tente outro cartão ou finalize com Pix.',
            'cc_rejected_max_attempts' => 'Limite de tentativas atingido para este cartão. Utilize outro cartão ou finalize com Pix.',
            'cc_rejected_other_reason' => 'Não foi possível aprovar a cobrança neste cartão. Tente outro cartão ou finalize via Pix.',
            'pending_contingency' => 'Seu pagamento está sendo processado pela operadora. Assim que aprovado, sua assinatura será ativada automaticamente.',
            'pending_review_manual' => 'Pagamento em análise de segurança pela operadora. Avisaremos assim que houver confirmação.',
            default => strtolower((string) $status) === 'in_process'
                ? 'Seu pagamento está em análise pela operadora e sua assinatura será liberada assim que aprovado.'
                : 'Não foi possível concluir o pagamento da assinatura no cartão. Tente novamente ou finalize com Pix.',
        };
    }
}
