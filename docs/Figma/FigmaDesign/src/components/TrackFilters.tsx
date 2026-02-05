import React from 'react';
import { Input } from './ui/input';
import { Button } from './ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from './ui/select';
import { Search, Filter, X } from 'lucide-react';

interface TrackFiltersProps {
  searchQuery: string;
  onSearchChange: (query: string) => void;
  sortBy: string;
  onSortChange: (sort: string) => void;
  genreFilter: string;
  onGenreFilterChange: (genre: string) => void;
  availableGenres: string[];
}

export function TrackFilters({
  searchQuery,
  onSearchChange,
  sortBy,
  onSortChange,
  genreFilter,
  onGenreFilterChange,
  availableGenres,
}: TrackFiltersProps) {
  const clearFilters = () => {
    onSearchChange('');
    onSortChange('rating');
    onGenreFilterChange('all');
  };

  const hasActiveFilters = searchQuery || (genreFilter && genreFilter !== 'all') || sortBy !== 'rating';

  return (
    <div className="space-y-4 p-4 bg-card rounded-lg border">
      <div className="flex items-center gap-2">
        <Filter className="w-4 h-4" />
        <span>Фильтры и поиск</span>
        {hasActiveFilters && (
          <Button
            variant="outline"
            size="sm"
            onClick={clearFilters}
            className="ml-auto"
          >
            <X className="w-3 h-3 mr-1" />
            Очистить
          </Button>
        )}
      </div>
      
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-muted-foreground" />
          <Input
            type="text"
            placeholder="Поиск по названию или исполнителю..."
            value={searchQuery}
            onChange={(e) => onSearchChange(e.target.value)}
            className="pl-10"
          />
        </div>
        
        <Select value={genreFilter} onValueChange={onGenreFilterChange}>
          <SelectTrigger>
            <SelectValue placeholder="Все жанры" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="all">Все жанры</SelectItem>
            {availableGenres.map((genre) => (
              <SelectItem key={genre} value={genre}>
                {genre}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        
        <Select value={sortBy} onValueChange={onSortChange}>
          <SelectTrigger>
            <SelectValue placeholder="Сортировка" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value="rating">По рейтингу (убыв.)</SelectItem>
            <SelectItem value="ratingCount">По кол-ву оценок</SelectItem>
            <SelectItem value="title">По названию</SelectItem>
            <SelectItem value="artist">По исполнителю</SelectItem>
            <SelectItem value="newest">Новые первыми</SelectItem>
          </SelectContent>
        </Select>
      </div>
    </div>
  );
}