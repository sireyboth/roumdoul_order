<?php

namespace App\Filament\App\Resources\Feedback\Pages;

use App\Enums\Feature;
use App\Filament\App\Resources\Feedback\FeedbackResource;
use App\Filament\App\Resources\Feedback\Widgets\FeedbackOverview;
use App\Filament\Shared\Locked;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;

class ListFeedback extends ListRecords
{
    protected static string $resource = FeedbackResource::class;

    /** Not in the plan: a "Locked" box on top. Ratings already received stay readable. */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Locked::callout(Feature::Feedback),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
        ]);
    }

    protected function getHeaderWidgets(): array
    {
        return [FeedbackOverview::class];
    }
}
