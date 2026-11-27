import type {
    EvaluationPeriodOption,
    ReviewTemplateOption,
} from '@/features/performance/types';
import type {
    KpiCriterion,
    KpiSetupPageProps,
    RatingScaleOption,
} from '../../types';
import type { PeriodDraft } from '../period-modal';

/**
 * What the guided setup shows in place of a step while something is being
 * written or changed — the same editors Company Setup uses, hosted inline so no
 * dialog opens on top of another.
 */
export type GuideEditor =
    | { kind: 'scale'; scale: RatingScaleOption | null }
    | { kind: 'criterion'; criterion: KpiCriterion | null }
    | { kind: 'framework'; template: ReviewTemplateOption | null }
    | {
          kind: 'period';
          period: EvaluationPeriodOption | null;
          initial?: Partial<PeriodDraft>;
      };

/** What every step is given. */
export type StepProps = {
    setup: KpiSetupPageProps;
    /** May change the setup (`setup.kpi.manage`), not only look at it. */
    canManage: boolean;
    onEdit: (editor: GuideEditor) => void;
};
