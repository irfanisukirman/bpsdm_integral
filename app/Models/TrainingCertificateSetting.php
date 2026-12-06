<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TrainingCertificateSetting extends Model
{
    protected $fillable=['training_id','name','template_path','number_format','start_sequence','issued_at','photo_size','requires_signature','include_photo','signer_user_id','created_by'];
    protected $casts=['issued_at'=>'date', 'requires_signature'=>'boolean', 'include_photo'=>'boolean'];
    public function signer()
    {
        return $this->belongsTo(User::class, 'signer_user_id');
    }

    public function readyForParticipant(): bool
    {
        return filled($this->template_path) && filled($this->issued_at)
            && \Illuminate\Support\Facades\Storage::disk('local')->exists($this->template_path)
            && (!$this->requires_signature || ($this->created_by && $this->signer?->hasTteNik()
                && $this->signer->hasAssignedRole('penandatangan')));
    }

    public function training(){return $this->belongsTo(Training::class);}
    public function certificates(){return $this->hasMany(ParticipantCertificate::class);}
}
