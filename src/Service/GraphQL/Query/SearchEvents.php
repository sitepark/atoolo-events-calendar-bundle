<?php

declare(strict_types=1);

namespace Atoolo\EventsCalendar\Service\GraphQL\Query;

use Atoolo\Events\Search\Types\Search\Input\Input\XSearchEventsInput;
use Atoolo\GraphQL\Search\Input\SearchInput;
use Atoolo\GraphQL\Search\Query\Context\ContextDispatcher;
use Atoolo\GraphQL\Search\Query\Search;
use Atoolo\GraphQL\Search\Query\SearchQueryFactory;
use Atoolo\GraphQL\Search\Service\SolrInputGuard;
use Exception;
use Overblog\GraphQLBundle\Annotation as GQL;
use Atoolo\Search\Dto\Search\Result\SearchResult;
use Overblog\GraphQLBundle\Error\UserError;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[GQL\Provider]
class SearchEvents
{
    private readonly SearchEventsFactory $factory;

    private readonly SolrInputGuard $inputGuard;

    public function __construct(
        private readonly \Atoolo\Search\Search $search,
        private readonly ContextDispatcher $contextDispatcher,
        private readonly LoggerInterface $logger = new NullLogger(),
        int $maxLimit = SearchQueryFactory::DEFAULT_MAX_LIMIT,
    ) {
        $this->factory = new SearchEventsFactory($maxLimit);
        $this->inputGuard = new SolrInputGuard();
    }

    #[GQL\Query(name: 'searchEvents', type: 'SearchResult!')]
    public function searchEvents(SearchInput $input): SearchResult
    {
        $this->inputGuard->assertSafe($input);
        if ($input->context !== null) {
            $this->contextDispatcher->dispatch($input->context);
        }
        $query = $this->factory->create($input);
        try {
            return $this->search->search($query);
        } catch (Exception $e) {
            // The exception message may contain backend details like the
            // complete Solr request, so the client only gets a generic one.
            $this->logger->error(
                'searchEvents failed: ' . $e->getMessage(),
                ['exception' => $e],
            );
            throw new UserError(Search::ERROR_MESSAGE, 0, $e);
        }
    }
}
