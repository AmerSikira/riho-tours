import WebsiteContentEditor from '@/components/arrangements/website-content-editor';
import type { WebsiteContent } from '@/components/arrangements/website-content-editor';

type Props = {
    arrangement: {
        id: string;
        sifra: string;
        naziv_putovanja: string;
        plan_putovanja?: string;
    } | null;
    content: WebsiteContent | null;
    categories: string[];
    tags: string[];
};

export default function EditWebsiteContent(props: Props) {
    return (
        <WebsiteContentEditor key={props.arrangement?.id ?? 'new'} {...props} />
    );
}
