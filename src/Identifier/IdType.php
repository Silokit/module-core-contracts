<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identifier;

/**
 * Prefixed ULID identifiers from contracts `schemas/common/id-*.schema.json`.
 * The case value is the schema name (id-<value>.schema.json); prefix() must match its pattern.
 * Silo identifiers use their own format: see SiloId.
 */
enum IdType: string
{
    case Account = 'account';
    case AgentClient = 'agent-client';
    case Audit = 'audit';
    case Case_ = 'case';
    case Change = 'change';
    case Client = 'client';
    case Connection = 'connection';
    case ControlEntry = 'control-entry';
    case Correlation = 'correlation';
    case Decision = 'decision';
    case Delegation = 'delegation';
    case Deployment = 'deployment';
    case Dispute = 'dispute';
    case DomainConnection = 'domain-connection';
    case Domain = 'domain';
    case EscrowLeg = 'escrow-leg';
    case Escrow = 'escrow';
    case Event = 'event';
    case Evidence = 'evidence';
    case FeeEntitlement = 'fee-entitlement';
    case FeeRule = 'fee-rule';
    case Freeze = 'freeze';
    case GigApplication = 'gig-application';
    case InboundMessage = 'inbound-message';
    case Gig = 'gig';
    case Journal = 'journal';
    case Message = 'message';
    case ModuleInstallation = 'module-installation';
    case Operation = 'operation';
    case Order = 'order';
    case PaymentIntent = 'payment-intent';
    case PaymentTransaction = 'payment-transaction';
    case PayeeAccount = 'payee-account';
    case PayerAccount = 'payer-account';
    case Payout = 'payout';
    case Persona = 'persona';
    case Person = 'person';
    case Policy = 'policy';
    case Product = 'product';
    case ProviderAccount = 'provider-account';
    case ProviderFeePolicy = 'provider-fee-policy';
    case ReadinessReport = 'readiness-report';
    case Receivable = 'receivable';
    case Reconciliation = 'reconciliation';
    case Recovery = 'recovery';
    case Refund = 'refund';
    case Request = 'request';
    case Review = 'review';
    case ServicePrincipal = 'service-principal';
    case SettingVersion = 'setting-version';
    case SplitShare = 'split-share';
    case StorageObject = 'storage-object';
    case Tombstone = 'tombstone';
    case Wallet = 'wallet';
    case WebhookEndpoint = 'webhook-endpoint';

    public function prefix(): string
    {
        return match ($this) {
            self::Account => 'acc_', self::AgentClient => 'agc_', self::Audit => 'aud_', self::Case_ => 'cas_', self::Change => 'chg_',
            self::Client => 'cli_', self::Connection => 'chn_', self::ControlEntry => 'ctl_', self::Correlation => 'cor_',
            self::Decision => 'dec_', self::Delegation => 'dlg_', self::Deployment => 'dpl_', self::Dispute => 'dsp_', self::Domain => 'dom_', self::DomainConnection => 'dcn_',
            self::EscrowLeg => 'leg_', self::Escrow => 'esc_', self::Event => 'evt_', self::Evidence => 'evd_',
            self::FeeEntitlement => 'fee_', self::FeeRule => 'fer_', self::Freeze => 'frz_', self::Gig => 'gig_', self::GigApplication => 'gap_', self::InboundMessage => 'inb_',
            self::Journal => 'jnl_', self::Message => 'msg_', self::ModuleInstallation => 'mdi_', self::Operation => 'opr_',
            self::Order => 'ord_', self::PaymentIntent => 'pin_', self::PaymentTransaction => 'ptx_',
            self::PayeeAccount => 'pya_', self::PayerAccount => 'pyr_', self::Payout => 'pot_', self::Persona => 'psn_', self::Person => 'per_', self::Policy => 'pol_',
            self::Product => 'prd_', self::ProviderAccount => 'pac_', self::ProviderFeePolicy => 'pfp_', self::ReadinessReport => 'rdy_', self::Receivable => 'rcb_', self::Reconciliation => 'rcn_',
            self::Recovery => 'rcv_', self::Refund => 'rfd_', self::Request => 'req_', self::Review => 'rvw_',
            self::ServicePrincipal => 'spn_', self::SettingVersion => 'stv_', self::SplitShare => 'shr_', self::StorageObject => 'obj_', self::Tombstone => 'tmb_', self::Wallet => 'wal_',
            self::WebhookEndpoint => 'whk_',
        };
    }
}
